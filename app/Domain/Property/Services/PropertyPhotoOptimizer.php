<?php

namespace App\Domain\Property\Services;

use App\Domain\Property\Models\PropertyPhoto;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class PropertyPhotoOptimizer
{
    public const int DEFAULT_MAX_BYTES = 200 * 1024;

    public const int DEFAULT_MAX_DIMENSION = 1600;

    /** @var array<int, int> */
    protected const array PRIMARY_QUALITY_STEPS = [82, 75, 68, 60, 52, 45, 38];

    /** @var array<int, int> */
    protected const array FALLBACK_QUALITY_STEPS = [72, 62, 52, 42, 34];

    /** @var array<int, int> */
    protected const array DIMENSION_FALLBACKS = [1280, 1024, 800, 640];

    /**
     * Optimize a tracked PropertyPhoto record on the public disk.
     *
     * @return array{
     *     status: string,
     *     original_bytes: int,
     *     new_bytes: int,
     *     saved_bytes: int,
     *     old_path: ?string,
     *     new_path: ?string,
     *     converted_format: bool,
     *     reason?: string,
     * }
     */
    public function optimizePropertyPhoto(
        PropertyPhoto $photo,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        int $maxDimension = self::DEFAULT_MAX_DIMENSION,
        bool $dryRun = false,
        ?string $backupDir = null,
    ): array {
        $relativePath = $photo->file_path;
        if (blank($relativePath)) {
            return $this->result('missing', 0, 0, null, null, false, 'Empty file_path.');
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            return $this->result('missing', 0, 0, $relativePath, $relativePath, false, 'File does not exist on public disk.');
        }

        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        if ($extension === 'svg') {
            $bytes = $disk->size($relativePath);

            return $this->result('skipped_svg', $bytes, $bytes, $relativePath, $relativePath);
        }

        $originalBytes = $disk->size($relativePath);
        if ($originalBytes <= $maxBytes) {
            return $this->result('skipped_under_limit', $originalBytes, $originalBytes, $relativePath, $relativePath);
        }

        $fullPath = $disk->path($relativePath);
        if (! $this->isSupportedRasterImage($fullPath)) {
            return $this->result('failed', $originalBytes, $originalBytes, $relativePath, $relativePath, false, 'Unsupported or invalid raster image.');
        }

        if ($dryRun) {
            $wouldConvert = ! in_array($extension, ['jpg', 'jpeg'], true);

            return $this->result('would_optimize', $originalBytes, $originalBytes, $relativePath, $relativePath, $wouldConvert);
        }

        if ($backupDir !== null) {
            $this->backupFile($fullPath, $backupDir, $relativePath);
        }

        $targetRelativePath = $this->resolveTargetRelativePath($disk, $relativePath);
        $targetFullPath = $disk->path($targetRelativePath);

        $fileResult = $this->optimizeFile($fullPath, $maxBytes, $maxDimension, $targetFullPath);
        if ($fileResult['status'] !== 'optimized') {
            return $this->result(
                $fileResult['status'],
                $originalBytes,
                $originalBytes,
                $relativePath,
                $relativePath,
                false,
                $fileResult['reason'] ?? null,
            );
        }

        $convertedFormat = $targetRelativePath !== $relativePath;
        if ($convertedFormat) {
            $photo->file_path = $targetRelativePath;
            $photo->saveQuietly();

            $isSharedByOtherRow = PropertyPhoto::query()
                ->where('file_path', $relativePath)
                ->where('id', '!=', $photo->id)
                ->exists();

            if (! $isSharedByOtherRow && $disk->exists($relativePath)) {
                $disk->delete($relativePath);
            }
        }

        return $this->result(
            'optimized',
            $originalBytes,
            $fileResult['new_bytes'],
            $relativePath,
            $targetRelativePath,
            $convertedFormat,
        );
    }

    /**
     * Optimize a standalone image file on disk to stay at or below $maxBytes.
     *
     * Non-JPEG raster files (PNG/WebP/GIF) are converted to progressive JPEG so
     * photographic assets reliably meet strict size caps and remain DomPDF-safe.
     *
     * @return array{
     *     status: string,
     *     original_bytes: int,
     *     new_bytes: int,
     *     saved_bytes: int,
     *     old_path: string,
     *     new_path: string,
     *     converted_format: bool,
     *     reason?: string,
     * }
     */
    public function optimizeFile(
        string $sourcePath,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        int $maxDimension = self::DEFAULT_MAX_DIMENSION,
        ?string $targetPath = null,
        bool $deleteSourceOnConvert = false,
    ): array {
        if (! is_file($sourcePath)) {
            return $this->result('missing', 0, 0, $sourcePath, $sourcePath, false, 'File not found.');
        }

        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if ($extension === 'svg') {
            $bytes = (int) filesize($sourcePath);

            return $this->result('skipped_svg', $bytes, $bytes, $sourcePath, $sourcePath);
        }

        $originalBytes = (int) filesize($sourcePath);
        if ($originalBytes <= $maxBytes) {
            return $this->result('skipped_under_limit', $originalBytes, $originalBytes, $sourcePath, $sourcePath);
        }

        $this->ensureMemoryLimit();

        $decoded = $this->loadGdImage($sourcePath);
        if ($decoded === null) {
            return $this->result('failed', $originalBytes, $originalBytes, $sourcePath, $sourcePath, false, 'Unable to decode image with GD.');
        }

        [$gdImage, $imageType] = $decoded;
        if ($imageType === IMAGETYPE_JPEG) {
            $gdImage = $this->autoRotateFromExif($gdImage, $sourcePath);
        }

        $binary = $this->compressToTargetSize($gdImage, $maxBytes, $maxDimension);
        imagedestroy($gdImage);

        if ($binary === null) {
            return $this->result('failed', $originalBytes, $originalBytes, $sourcePath, $sourcePath, false, 'Failed to encode JPEG image.');
        }

        $newBytes = strlen($binary);
        if ($newBytes >= $originalBytes) {
            return $this->result('skipped_not_smaller', $originalBytes, $originalBytes, $sourcePath, $sourcePath);
        }

        $resolvedTarget = $targetPath ?? $this->resolveTargetFullPath($sourcePath);
        $targetDir = dirname($resolvedTarget);
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        if (! $this->writeAtomically($resolvedTarget, $binary)) {
            return $this->result('failed', $originalBytes, $originalBytes, $sourcePath, $sourcePath, false, 'Failed writing optimized image.');
        }

        $convertedFormat = $resolvedTarget !== $sourcePath;
        if ($convertedFormat && $deleteSourceOnConvert && is_file($sourcePath)) {
            @unlink($sourcePath);
        }

        return $this->result(
            'optimized',
            $originalBytes,
            $newBytes,
            $sourcePath,
            $resolvedTarget,
            $convertedFormat,
        );
    }

    /**
     * Check whether the file is a valid GD-supported raster image.
     */
    protected function isSupportedRasterImage(string $fullPath): bool
    {
        $info = @getimagesize($fullPath);
        if (! is_array($info)) {
            return false;
        }

        return in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true);
    }

    /**
     * Decode a JPEG, PNG, WebP, or GIF file into a GD image resource.
     *
     * @return array{0: GdImage, 1: int}|null
     */
    protected function loadGdImage(string $fullPath): ?array
    {
        $info = @getimagesize($fullPath);
        if (! is_array($info)) {
            return null;
        }

        $imageType = $info[2];
        $image = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($fullPath),
            IMAGETYPE_PNG => @imagecreatefrompng($fullPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($fullPath) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($fullPath),
            default => false,
        };

        if (! $image instanceof GdImage) {
            return null;
        }

        return [$image, $imageType];
    }

    /**
     * Normalize pixel orientation according to EXIF Orientation tags before GD strips metadata.
     */
    protected function autoRotateFromExif(GdImage $image, string $fullPath): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($fullPath);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        return match ($orientation) {
            2 => $this->flipImage($image, IMG_FLIP_HORIZONTAL),
            3 => $this->rotateImage($image, 180),
            4 => $this->rotateImage($this->flipImage($image, IMG_FLIP_HORIZONTAL), 180),
            5 => $this->rotateImage($this->flipImage($image, IMG_FLIP_HORIZONTAL), 90),
            6 => $this->rotateImage($image, -90),
            7 => $this->rotateImage($this->flipImage($image, IMG_FLIP_HORIZONTAL), -90),
            8 => $this->rotateImage($image, 90),
            default => $image,
        };
    }

    protected function flipImage(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    protected function rotateImage(GdImage $image, int $degrees): GdImage
    {
        $rotated = @imagerotate($image, $degrees, 0);
        if (! $rotated instanceof GdImage) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * Search across target dimensions and JPEG qualities for the highest-quality binary <= $maxBytes.
     */
    protected function compressToTargetSize(GdImage $source, int $maxBytes, int $maxDimension): ?string
    {
        $origWidth = imagesx($source);
        $origHeight = imagesy($source);
        $longestEdge = max($origWidth, $origHeight);

        $firstMaxEdge = min($maxDimension, $longestEdge);
        $dimensionCandidates = [$firstMaxEdge];
        foreach (self::DIMENSION_FALLBACKS as $fallbackEdge) {
            if ($fallbackEdge < $firstMaxEdge) {
                $dimensionCandidates[] = $fallbackEdge;
            }
        }

        $smallestBinary = null;
        $smallestSize = PHP_INT_MAX;

        foreach ($dimensionCandidates as $idx => $edgeLimit) {
            $canvas = $this->resampleOntoWhiteCanvas($source, $origWidth, $origHeight, $edgeLimit);
            if (! $canvas instanceof GdImage) {
                continue;
            }

            $qualitySteps = $idx === 0 ? self::PRIMARY_QUALITY_STEPS : self::FALLBACK_QUALITY_STEPS;
            foreach ($qualitySteps as $quality) {
                $binary = $this->encodeProgressiveJpeg($canvas, $quality);
                if ($binary === null) {
                    continue;
                }

                $size = strlen($binary);
                if ($size < $smallestSize) {
                    $smallestSize = $size;
                    $smallestBinary = $binary;
                }

                if ($size <= $maxBytes) {
                    imagedestroy($canvas);

                    return $binary;
                }
            }

            imagedestroy($canvas);
        }

        return $smallestBinary;
    }

    /**
     * Resize (preserving aspect ratio, without upscaling) onto a white-backed truecolor canvas.
     */
    protected function resampleOntoWhiteCanvas(GdImage $source, int $origWidth, int $origHeight, int $maxEdge): ?GdImage
    {
        $longest = max($origWidth, $origHeight);
        $scale = $longest > $maxEdge ? ($maxEdge / $longest) : 1.0;

        $targetWidth = max(1, (int) round($origWidth * $scale));
        $targetHeight = max(1, (int) round($origHeight * $scale));

        $canvas = @imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $canvas instanceof GdImage) {
            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $origWidth, $origHeight);
        imageinterlace($canvas, true);

        return $canvas;
    }

    protected function encodeProgressiveJpeg(GdImage $canvas, int $quality): ?string
    {
        ob_start();
        $ok = @imagejpeg($canvas, null, $quality);
        $binary = ob_get_clean();

        if (! $ok || ! is_string($binary) || $binary === '') {
            return null;
        }

        return $binary;
    }

    /**
     * Preserve .jpg/.jpeg filenames; convert .png/.webp/.gif filenames to a collision-free .jpg path.
     */
    protected function resolveTargetRelativePath(Filesystem $disk, string $relativePath): string
    {
        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg'], true)) {
            return $relativePath;
        }

        $dir = pathinfo($relativePath, PATHINFO_DIRNAME);
        $base = pathinfo($relativePath, PATHINFO_FILENAME);
        $prefix = ($dir !== '' && $dir !== '.') ? $dir.'/' : '';

        $candidate = "{$prefix}{$base}.jpg";
        $suffix = 1;
        while ($disk->exists($candidate)) {
            $candidate = "{$prefix}{$base}-{$suffix}.jpg";
            $suffix++;
        }

        return $candidate;
    }

    protected function resolveTargetFullPath(string $sourcePath): string
    {
        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg'], true)) {
            return $sourcePath;
        }

        $dir = pathinfo($sourcePath, PATHINFO_DIRNAME);
        $base = pathinfo($sourcePath, PATHINFO_FILENAME);

        $candidate = "{$dir}/{$base}.jpg";
        $suffix = 1;
        while (file_exists($candidate)) {
            $candidate = "{$dir}/{$base}-{$suffix}.jpg";
            $suffix++;
        }

        return $candidate;
    }

    protected function writeAtomically(string $targetPath, string $binary): bool
    {
        $tmpPath = $targetPath.'.tmp-'.bin2hex(random_bytes(4));
        $written = @file_put_contents($tmpPath, $binary);

        if ($written !== strlen($binary)) {
            @unlink($tmpPath);

            return false;
        }

        if (! @rename($tmpPath, $targetPath)) {
            @unlink($tmpPath);

            return false;
        }

        return true;
    }

    protected function backupFile(string $sourceFullPath, string $backupDir, string $relativePath): void
    {
        $destFull = rtrim($backupDir, '/').'/'.ltrim($relativePath, '/');
        $destParent = dirname($destFull);
        if (! is_dir($destParent)) {
            @mkdir($destParent, 0755, true);
        }

        if (! file_exists($destFull)) {
            @copy($sourceFullPath, $destFull);
        }
    }

    protected function ensureMemoryLimit(): void
    {
        $current = ini_get('memory_limit');
        if ($current === false || $current === '-1') {
            return;
        }

        $bytes = $this->parseIniSize($current);
        if ($bytes > 0 && $bytes < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
    }

    protected function parseIniSize(string $size): int
    {
        $unit = strtolower(substr(trim($size), -1));
        $value = (int) $size;

        return match ($unit) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
    }

    /**
     * @return array{
     *     status: string,
     *     original_bytes: int,
     *     new_bytes: int,
     *     saved_bytes: int,
     *     old_path: ?string,
     *     new_path: ?string,
     *     converted_format: bool,
     *     reason?: string,
     * }
     */
    protected function result(
        string $status,
        int $originalBytes,
        int $newBytes,
        ?string $oldPath,
        ?string $newPath,
        bool $convertedFormat = false,
        ?string $reason = null,
    ): array {
        $payload = [
            'status' => $status,
            'original_bytes' => $originalBytes,
            'new_bytes' => $newBytes,
            'saved_bytes' => max(0, $originalBytes - $newBytes),
            'old_path' => $oldPath,
            'new_path' => $newPath,
            'converted_format' => $convertedFormat,
        ];

        if ($reason !== null) {
            $payload['reason'] = $reason;
        }

        return $payload;
    }
}
