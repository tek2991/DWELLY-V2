<?php

namespace App\Domain\Property\Observers;

use App\Domain\Property\Models\PropertyPhoto;
use App\Domain\Property\Services\PropertyPhotoOptimizer;
use Illuminate\Support\Facades\Log;

class PropertyPhotoObserver
{
    /**
     * Automatically optimize newly uploaded or replaced property photos to <= 200 KB.
     */
    public function saved(PropertyPhoto $photo): void
    {
        if (! $photo->wasRecentlyCreated && ! $photo->wasChanged('file_path')) {
            return;
        }

        if (blank($photo->file_path)) {
            return;
        }

        try {
            app(PropertyPhotoOptimizer::class)->optimizePropertyPhoto($photo);
        } catch (\Throwable $e) {
            Log::warning("PropertyPhotoObserver: Failed to optimize photo {$photo->id}: {$e->getMessage()}");
        }
    }
}
