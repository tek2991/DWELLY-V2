<?php

namespace Tests\Feature;

use App\Domain\Property\Models\Property;
use App\Domain\Property\Models\PropertyPhoto;
use App\Domain\Property\Services\PropertyCsvImportService;
use App\Domain\Property\Services\PropertyPhotoOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OptimizePropertyPhotosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_command_optimizes_large_jpeg_under_200kb_and_resizes_dimensions(): void
    {
        $property = $this->createProperty('OPT-001');
        $relativePath = 'property-photos/OPT-001_living.jpg';

        $this->putNoisyJpeg($relativePath, 2400, 1800, 95);
        $originalSize = Storage::disk('public')->size($relativePath);
        $this->assertGreaterThan(200 * 1024, $originalSize);

        $photo = PropertyPhoto::withoutEvents(fn () => PropertyPhoto::create([
            'property_id' => $property->id,
            'file_path' => $relativePath,
            'title' => 'Living Room',
            'is_featured' => true,
            'is_visible' => true,
            'order_column' => 1,
        ]));

        $this->artisan('dwelly:optimize-property-photos')
            ->expectsOutputToContain('Optimized')
            ->assertExitCode(0);

        $photo->refresh();
        $this->assertSame($relativePath, $photo->file_path);

        $newSize = Storage::disk('public')->size($relativePath);
        $this->assertLessThanOrEqual(200 * 1024, $newSize);
        $this->assertLessThan($originalSize, $newSize);

        $info = getimagesize(Storage::disk('public')->path($relativePath));
        $this->assertNotFalse($info);
        $this->assertLessThanOrEqual(1600, $info[0]);
        $this->assertLessThanOrEqual(1600, $info[1]);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
    }

    public function test_command_converts_large_png_to_jpeg_and_updates_db_record(): void
    {
        $property = $this->createProperty('OPT-002');
        $pngPath = 'property-photos/OPT-002_kitchen.png';

        $this->putNoisyPng($pngPath, 900, 700);
        $this->assertGreaterThan(200 * 1024, Storage::disk('public')->size($pngPath));

        $photo = PropertyPhoto::withoutEvents(fn () => PropertyPhoto::create([
            'property_id' => $property->id,
            'file_path' => $pngPath,
            'title' => 'Kitchen',
            'is_featured' => true,
            'is_visible' => true,
            'order_column' => 1,
        ]));

        $this->artisan('dwelly:optimize-property-photos')
            ->assertExitCode(0);

        $photo->refresh();
        $expectedJpgPath = 'property-photos/OPT-002_kitchen.jpg';

        $this->assertSame($expectedJpgPath, $photo->file_path);
        $this->assertFalse(Storage::disk('public')->exists($pngPath));
        $this->assertTrue(Storage::disk('public')->exists($expectedJpgPath));
        $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($expectedJpgPath));
    }

    public function test_command_skips_svg_and_files_already_under_limit(): void
    {
        $property = $this->createProperty('OPT-003');
        $smallPath = 'property-photos/OPT-003_small.jpg';
        $svgPath = 'property-photos/OPT-003_exterior.svg';

        $this->putSolidJpeg($smallPath, 600, 400);
        $smallOriginalContent = Storage::disk('public')->get($smallPath);
        $svgContent = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"></svg>';
        Storage::disk('public')->put($svgPath, $svgContent);

        PropertyPhoto::withoutEvents(function () use ($property, $smallPath, $svgPath): void {
            PropertyPhoto::create([
                'property_id' => $property->id,
                'file_path' => $smallPath,
                'is_featured' => true,
                'is_visible' => true,
                'order_column' => 1,
            ]);
            PropertyPhoto::create([
                'property_id' => $property->id,
                'file_path' => $svgPath,
                'is_featured' => false,
                'is_visible' => true,
                'order_column' => 2,
            ]);
        });

        $this->artisan('dwelly:optimize-property-photos')
            ->assertExitCode(0);

        $this->assertSame($smallOriginalContent, Storage::disk('public')->get($smallPath));
        $this->assertSame($svgContent, Storage::disk('public')->get($svgPath));
    }

    public function test_dry_run_does_not_modify_files_or_database(): void
    {
        $property = $this->createProperty('OPT-004');
        $pngPath = 'property-photos/OPT-004_bedroom.png';
        $this->putNoisyPng($pngPath, 900, 700);
        $originalSize = Storage::disk('public')->size($pngPath);

        $photo = PropertyPhoto::withoutEvents(fn () => PropertyPhoto::create([
            'property_id' => $property->id,
            'file_path' => $pngPath,
            'is_featured' => true,
            'is_visible' => true,
            'order_column' => 1,
        ]));

        $this->artisan('dwelly:optimize-property-photos --dry-run')
            ->expectsOutputToContain('DRY RUN')
            ->expectsOutputToContain('Would Optimize (> limit)')
            ->assertExitCode(0);

        $photo->refresh();
        $this->assertSame($pngPath, $photo->file_path);
        $this->assertTrue(Storage::disk('public')->exists($pngPath));
        $this->assertSame($originalSize, Storage::disk('public')->size($pngPath));
    }

    public function test_property_filter_and_include_orphans_options(): void
    {
        $propA = $this->createProperty('OPT-A');
        $propB = $this->createProperty('OPT-B');

        $pathA = 'property-photos/OPT-A_room.jpg';
        $pathB = 'property-photos/OPT-B_room.jpg';
        $orphanPath = 'property-photos/orphan_large.jpg';

        $this->putNoisyJpeg($pathA, 2200, 1600, 95);
        $this->putNoisyJpeg($pathB, 2200, 1600, 95);
        $this->putNoisyJpeg($orphanPath, 2200, 1600, 95);

        $origBSize = Storage::disk('public')->size($pathB);
        $origOrphanSize = Storage::disk('public')->size($orphanPath);

        PropertyPhoto::withoutEvents(function () use ($propA, $propB, $pathA, $pathB): void {
            PropertyPhoto::create([
                'property_id' => $propA->id,
                'file_path' => $pathA,
                'is_featured' => true,
                'is_visible' => true,
                'order_column' => 1,
            ]);
            PropertyPhoto::create([
                'property_id' => $propB->id,
                'file_path' => $pathB,
                'is_featured' => true,
                'is_visible' => true,
                'order_column' => 1,
            ]);
        });

        // Scope to OPT-A only: OPT-B and orphan remain untouched
        $this->artisan('dwelly:optimize-property-photos --property=OPT-A')
            ->assertExitCode(0);

        $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($pathA));
        $this->assertSame($origBSize, Storage::disk('public')->size($pathB));
        $this->assertSame($origOrphanSize, Storage::disk('public')->size($orphanPath));

        // Now run with --include-orphans across all properties
        $this->artisan('dwelly:optimize-property-photos --include-orphans')
            ->assertExitCode(0);

        $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($pathB));
        $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($orphanPath));
    }

    public function test_backup_option_preserves_original_file(): void
    {
        $property = $this->createProperty('OPT-BKP');
        $relativePath = 'property-photos/OPT-BKP_hall.jpg';
        $this->putNoisyJpeg($relativePath, 2200, 1600, 95);
        $originalContents = Storage::disk('public')->get($relativePath);

        PropertyPhoto::withoutEvents(fn () => PropertyPhoto::create([
            'property_id' => $property->id,
            'file_path' => $relativePath,
            'is_featured' => true,
            'is_visible' => true,
            'order_column' => 1,
        ]));

        $backupRoot = storage_path('app/private/property-photos-backup');
        $beforeDirs = is_dir($backupRoot) ? File::directories($backupRoot) : [];

        try {
            $this->artisan('dwelly:optimize-property-photos --backup')
                ->assertExitCode(0);

            $afterDirs = is_dir($backupRoot) ? File::directories($backupRoot) : [];
            $newDirs = array_values(array_diff($afterDirs, $beforeDirs));
            $this->assertCount(1, $newDirs);

            $backedUpFile = $newDirs[0].'/'.$relativePath;
            $this->assertFileExists($backedUpFile);
            $this->assertSame($originalContents, file_get_contents($backedUpFile));
            $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($relativePath));
        } finally {
            $afterDirs = is_dir($backupRoot) ? File::directories($backupRoot) : [];
            foreach (array_diff($afterDirs, $beforeDirs) as $createdDir) {
                File::deleteDirectory($createdDir);
            }
        }
    }

    public function test_observer_automatically_optimizes_photos_on_create_and_file_replacement(): void
    {
        $property = $this->createProperty('OPT-OBS');
        $initialPath = 'property-photos/OPT-OBS_initial.jpg';
        $this->putNoisyJpeg($initialPath, 2400, 1800, 95);
        $this->assertGreaterThan(200 * 1024, Storage::disk('public')->size($initialPath));

        $photo = PropertyPhoto::create([
            'property_id' => $property->id,
            'file_path' => $initialPath,
            'title' => 'Initial',
            'is_featured' => true,
            'is_visible' => true,
            'order_column' => 1,
        ]);

        $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($photo->file_path));

        // Replacing file_path with a large PNG triggers conversion + optimization
        $replacementPng = 'property-photos/OPT-OBS_replaced.png';
        $this->putNoisyPng($replacementPng, 900, 700);
        $this->assertGreaterThan(200 * 1024, Storage::disk('public')->size($replacementPng));

        $photo->update(['file_path' => $replacementPng]);
        $photo->refresh();

        $this->assertSame('property-photos/OPT-OBS_replaced.jpg', $photo->file_path);
        $this->assertFalse(Storage::disk('public')->exists($replacementPng));
        $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($photo->file_path));

        // Non-file metadata update remains untouched
        $sizeBeforeTitleChange = Storage::disk('public')->size($photo->file_path);
        $photo->update(['title' => 'Updated Title']);
        $this->assertSame($sizeBeforeTitleChange, Storage::disk('public')->size($photo->file_path));
    }

    public function test_optimizer_auto_rotates_exif_orientation_6_before_stripping_metadata(): void
    {
        $relativePath = 'property-photos/OPT-EXIF_rotated.jpg';
        $this->putNoisyJpeg($relativePath, 2000, 1200, 95);
        $fullPath = Storage::disk('public')->path($relativePath);

        // Inject minimal APP1 EXIF Orientation=6 (90 deg CW) into the JPEG header
        $this->injectExifOrientation6($fullPath);
        $exif = @exif_read_data($fullPath);
        $this->assertSame(6, (int) ($exif['Orientation'] ?? 0));

        $result = app(PropertyPhotoOptimizer::class)->optimizeFile($fullPath);
        $this->assertSame('optimized', $result['status']);
        $this->assertLessThanOrEqual(200 * 1024, $result['new_bytes']);

        // Landscape 2000x1200 rotated 90 deg becomes portrait (height > width)
        $info = getimagesize($fullPath);
        $this->assertNotFalse($info);
        $this->assertGreaterThan($info[0], $info[1], 'Expected portrait dimensions after Orientation=6 rotation.');
    }

    public function test_csv_import_service_optimizes_copied_photos_and_converts_pngs_to_jpeg(): void
    {
        $property = $this->createProperty('OPT-CSV');
        $sourceDir = storage_path('framework/testing/opt_csv_source');
        $photosDir = $sourceDir.'/photos';
        File::ensureDirectoryExists($photosDir);

        try {
            $this->writeNoisyJpegToPath($photosDir.'/01_front.jpg', 2400, 1800, 95);
            $this->writeNoisyPngToPath($photosDir.'/02_room.png', 900, 700);

            $service = new class extends PropertyCsvImportService
            {
                public function runAttachPhotos(Property $property, string $propDir): void
                {
                    $this->attachPropertyPhotos($property, null, $propDir);
                }
            };

            $service->runAttachPhotos($property, $sourceDir);

            $photos = $property->photos()->orderBy('order_column')->get();
            $this->assertCount(2, $photos);
            $this->assertSame('property-photos/OPT-CSV_01_front.jpg', $photos[0]->file_path);
            $this->assertSame('property-photos/OPT-CSV_02_room.jpg', $photos[1]->file_path);
            $this->assertFalse(Storage::disk('public')->exists('property-photos/OPT-CSV_02_room.png'));
            $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($photos[0]->file_path));
            $this->assertLessThanOrEqual(200 * 1024, Storage::disk('public')->size($photos[1]->file_path));
        } finally {
            File::deleteDirectory($sourceDir);
        }
    }

    protected function createProperty(string $code): Property
    {
        return Property::create([
            'code' => $code,
            'building_name' => "Building {$code}",
            'status' => 'Vacant',
        ]);
    }

    protected function putNoisyJpeg(string $relativePath, int $width, int $height, int $quality): void
    {
        $fullPath = Storage::disk('public')->path($relativePath);
        File::ensureDirectoryExists(dirname($fullPath));
        $this->writeNoisyJpegToPath($fullPath, $width, $height, $quality);
    }

    protected function putNoisyPng(string $relativePath, int $width, int $height): void
    {
        $fullPath = Storage::disk('public')->path($relativePath);
        File::ensureDirectoryExists(dirname($fullPath));
        $this->writeNoisyPngToPath($fullPath, $width, $height);
    }

    protected function writeNoisyJpegToPath(string $fullPath, int $width, int $height, int $quality): void
    {
        $img = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 4) {
                $color = imagecolorallocate($img, ($x * 37 + $y * 13) % 256, ($x * 17 + $y * 53) % 256, ($x * 71 + $y * 29) % 256);
                imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, $color);
            }
        }
        imagejpeg($img, $fullPath, $quality);
        imagedestroy($img);
    }

    protected function writeNoisyPngToPath(string $fullPath, int $width, int $height): void
    {
        $img = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 2) {
            for ($x = 0; $x < $width; $x += 2) {
                $color = imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
                imagefilledrectangle($img, $x, $y, $x + 1, $y + 1, $color);
            }
        }
        imagepng($img, $fullPath, 6);
        imagedestroy($img);
    }

    protected function putSolidJpeg(string $relativePath, int $width, int $height): void
    {
        $fullPath = Storage::disk('public')->path($relativePath);
        File::ensureDirectoryExists(dirname($fullPath));

        $img = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($img, 200, 210, 220);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);
        imagejpeg($img, $fullPath, 80);
        imagedestroy($img);
    }

    protected function injectExifOrientation6(string $jpegPath): void
    {
        $jpeg = file_get_contents($jpegPath);
        $this->assertIsString($jpeg);
        $this->assertSame("\xFF\xD8", substr($jpeg, 0, 2));

        // Build minimal Big-Endian TIFF with 1 IFD0 entry: Tag 0x0112 (Orientation), Type 3 (SHORT), Count 1, Value 6
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"
            ."\x00\x01"
            ."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"
            ."\x00\x00\x00\x00";
        $payload = "Exif\x00\x00".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        file_put_contents($jpegPath, "\xFF\xD8".$app1.substr($jpeg, 2));
    }
}
