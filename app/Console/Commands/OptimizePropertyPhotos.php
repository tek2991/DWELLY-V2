<?php

namespace App\Console\Commands;

use App\Domain\Property\Models\PropertyPhoto;
use App\Domain\Property\Services\PropertyPhotoOptimizer;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class OptimizePropertyPhotos extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dwelly:optimize-property-photos
                            {--max-kb=200 : Maximum allowed file size in KB}
                            {--max-dim=1600 : Maximum width or height in pixels}
                            {--property= : Limit optimization to a specific property code (e.g. GAU-0004)}
                            {--include-orphans : Also optimize unreferenced raster files in property-photos/ on the public disk}
                            {--dry-run : Report photos exceeding --max-kb without modifying files or database records}
                            {--backup : Copy original files to storage/app/private/property-photos-backup before modifying}
                            {--force : Run without confirmation prompt in production}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Resize and compress property photos on the public disk to fit within a maximum KB size';

    /**
     * Execute the console command.
     */
    public function handle(PropertyPhotoOptimizer $optimizer): int
    {
        $maxKb = (int) $this->option('max-kb');
        $maxDim = (int) $this->option('max-dim');
        $propertyCode = $this->option('property');
        $includeOrphans = (bool) $this->option('include-orphans');
        $dryRun = (bool) $this->option('dry-run');
        $useBackup = (bool) $this->option('backup');

        if ($maxKb < 10) {
            $this->error('Option --max-kb must be at least 10.');

            return self::FAILURE;
        }

        if ($maxDim < 100) {
            $this->error('Option --max-dim must be at least 100.');

            return self::FAILURE;
        }

        $maxBytes = $maxKb * 1024;
        $backupDir = (! $dryRun && $useBackup)
            ? storage_path('app/private/property-photos-backup/'.now()->format('Ymd_His'))
            : null;

        $this->info('=================================================');
        $this->info(' Dwelly Property Photos Optimizer');
        $this->info('=================================================');
        $this->line("Target Max Size: <comment>{$maxKb} KB</comment>");
        $this->line("Max Dimension:   <comment>{$maxDim}px</comment>");
        $this->line('Property Scope:  <comment>'.($propertyCode ?: 'All properties').'</comment>');
        $this->line('Include Orphans: <comment>'.($includeOrphans && ! $propertyCode ? 'Yes' : 'No').'</comment>');
        $this->line('Execution Mode:  '.($dryRun ? '<fg=yellow;options=bold>DRY RUN (No changes written)</>' : '<fg=green;options=bold>LIVE OPTIMIZATION</>'));
        if ($backupDir !== null) {
            $this->line("Backup Path:     <comment>{$backupDir}</comment>");
        }
        $this->newLine();

        if (! $dryRun && app()->environment('production') && ! $this->option('force')) {
            if (! $this->confirm('You are in production! Do you wish to proceed with optimizing property photos?')) {
                $this->warn('Aborted by user.');

                return self::SUCCESS;
            }
        }

        $query = PropertyPhoto::query();
        if ($propertyCode) {
            $query->whereHas('property', fn ($q) => $q->where('code', $propertyCode));
        }

        $totalTracked = (clone $query)->count();
        $orphanPaths = ($includeOrphans && ! $propertyCode) ? $this->findOrphanPaths() : [];
        $totalItems = $totalTracked + count($orphanPaths);

        if ($totalItems === 0) {
            $this->warn('No matching property photos found.');

            return self::SUCCESS;
        }

        $stats = [
            'inspected' => 0,
            'optimized' => 0,
            'would_optimize' => 0,
            'converted' => 0,
            'skipped_under_limit' => 0,
            'skipped_svg' => 0,
            'skipped_not_smaller' => 0,
            'missing' => 0,
            'failed' => 0,
            'before_bytes' => 0,
            'after_bytes' => 0,
            'saved_bytes' => 0,
        ];
        $failures = [];

        $bar = $this->output->createProgressBar($totalItems);
        $bar->start();

        $query->chunkById(100, function ($photos) use (
            $optimizer,
            $maxBytes,
            $maxDim,
            $dryRun,
            $backupDir,
            &$stats,
            &$failures,
            $bar,
        ): void {
            foreach ($photos as $photo) {
                $result = $optimizer->optimizePropertyPhoto($photo, $maxBytes, $maxDim, $dryRun, $backupDir);
                $this->recordResult($stats, $failures, $result);
                $bar->advance();
            }
        });

        if (! empty($orphanPaths)) {
            $disk = Storage::disk('public');
            foreach ($orphanPaths as $relativePath) {
                $result = $this->processOrphan($optimizer, $disk, $relativePath, $maxBytes, $maxDim, $dryRun, $backupDir);
                $this->recordResult($stats, $failures, $result);
                $bar->advance();
            }
        }

        $bar->finish();
        $this->newLine(2);

        $rows = [
            ['Total Inspected', (string) $stats['inspected']],
            [$dryRun ? 'Would Optimize (> limit)' : 'Optimized', (string) ($dryRun ? $stats['would_optimize'] : $stats['optimized'])],
            ['Converted to JPEG', (string) $stats['converted']],
            ['Skipped (<= '.$maxKb.' KB)', (string) $stats['skipped_under_limit']],
            ['Skipped (SVG)', (string) $stats['skipped_svg']],
            ['Skipped (Not Smaller)', (string) $stats['skipped_not_smaller']],
            ['Missing on Disk', (string) $stats['missing']],
            ['Failed', (string) $stats['failed']],
            ['Original Size (Target Files)', $this->formatBytes($stats['before_bytes'])],
        ];

        if (! $dryRun) {
            $rows[] = ['Final Size (Optimized Files)', $this->formatBytes($stats['after_bytes'])];
            $rows[] = ['Total Space Saved', $this->formatBytes($stats['saved_bytes'])];
        }

        $this->table(['Metric', 'Value'], $rows);

        if (! empty($failures)) {
            $this->newLine();
            $this->error('Failures encountered:');
            foreach (array_slice($failures, 0, 20) as $failure) {
                $this->line("  - <fg=red>{$failure['path']}</>: {$failure['reason']}");
            }
            if (count($failures) > 20) {
                $this->line('  ... and '.(count($failures) - 20).' more.');
            }
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Find files inside property-photos/ on the public disk that have no PropertyPhoto DB record.
     *
     * @return array<int, string>
     */
    protected function findOrphanPaths(): array
    {
        $disk = Storage::disk('public');
        if (! $disk->exists('property-photos')) {
            return [];
        }

        $tracked = array_flip(
            PropertyPhoto::query()
                ->whereNotNull('file_path')
                ->pluck('file_path')
                ->all()
        );

        $orphans = [];
        foreach ($disk->files('property-photos') as $filePath) {
            if (! isset($tracked[$filePath])) {
                $orphans[] = $filePath;
            }
        }

        return $orphans;
    }

    /**
     * Optimize a single unreferenced file on the public disk.
     *
     * @return array<string, mixed>
     */
    protected function processOrphan(
        PropertyPhotoOptimizer $optimizer,
        Filesystem $disk,
        string $relativePath,
        int $maxBytes,
        int $maxDim,
        bool $dryRun,
        ?string $backupDir,
    ): array {
        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        $bytes = $disk->exists($relativePath) ? $disk->size($relativePath) : 0;

        if ($extension === 'svg') {
            return [
                'status' => 'skipped_svg',
                'original_bytes' => $bytes,
                'new_bytes' => $bytes,
                'saved_bytes' => 0,
                'old_path' => $relativePath,
                'new_path' => $relativePath,
                'converted_format' => false,
            ];
        }

        if ($bytes <= $maxBytes) {
            return [
                'status' => 'skipped_under_limit',
                'original_bytes' => $bytes,
                'new_bytes' => $bytes,
                'saved_bytes' => 0,
                'old_path' => $relativePath,
                'new_path' => $relativePath,
                'converted_format' => false,
            ];
        }

        $fullPath = $disk->path($relativePath);
        if ($dryRun) {
            $wouldConvert = ! in_array($extension, ['jpg', 'jpeg'], true);

            return [
                'status' => 'would_optimize',
                'original_bytes' => $bytes,
                'new_bytes' => $bytes,
                'saved_bytes' => 0,
                'old_path' => $relativePath,
                'new_path' => $relativePath,
                'converted_format' => $wouldConvert,
            ];
        }

        if ($backupDir !== null) {
            $destFull = rtrim($backupDir, '/').'/'.ltrim($relativePath, '/');
            $destParent = dirname($destFull);
            if (! is_dir($destParent)) {
                @mkdir($destParent, 0755, true);
            }
            if (! file_exists($destFull)) {
                @copy($fullPath, $destFull);
            }
        }

        return $optimizer->optimizeFile($fullPath, $maxBytes, $maxDim, deleteSourceOnConvert: true);
    }

    /**
     * Accumulate stats and failure details from a single optimization result.
     *
     * @param  array<string, int>  $stats
     * @param  array<int, array{path: string, reason: string}>  $failures
     * @param  array<string, mixed>  $result
     */
    protected function recordResult(array &$stats, array &$failures, array $result): void
    {
        $stats['inspected']++;
        $status = $result['status'];

        if (isset($stats[$status])) {
            $stats[$status]++;
        }

        if (in_array($status, ['optimized', 'would_optimize'], true)) {
            $stats['before_bytes'] += (int) $result['original_bytes'];
            $stats['after_bytes'] += (int) $result['new_bytes'];
            $stats['saved_bytes'] += (int) $result['saved_bytes'];
        }

        if (! empty($result['converted_format'])) {
            $stats['converted']++;
        }

        if ($status === 'failed') {
            $failures[] = [
                'path' => (string) ($result['old_path'] ?? 'unknown'),
                'reason' => (string) ($result['reason'] ?? 'Unknown error'),
            ];
        }
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024 * 1024), 2).' GB';
        }

        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 2).' MB';
        }

        return number_format($bytes / 1024, 1).' KB';
    }
}
