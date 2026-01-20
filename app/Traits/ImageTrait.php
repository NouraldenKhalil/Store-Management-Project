<?php

namespace App\Traits;

use Illuminate\Support\Facades\Storage;

trait ImageTrait
{
    public function uploadImage($modelName, $image)
    {
        if (isset($image)) {
            $path = $image->store($modelName.'_images', 'public');
            return $path;
        }
        return null;
    }

    public function updateImage($modelName, $image_owner, $image, $key)
    {
        if (isset($image)) {
            if ($image_owner->$key) {
                Storage::disk('public')->delete($image_owner->$key);
            }
            return $image->store($modelName.'_images', 'public');
        }
        return $image_owner->$key;
    }

    public function deleteImages($images)
    {
        $images = array_filter($images);
        if (!empty($images)) {
            foreach ($images as $image) {
                Storage::disk('public')->delete($image);
            }
        }
    }

    protected function getImageUrl($image_owner)
    {
        if (empty($image_owner->image)) {
            return null;
        }

        if (str_starts_with($image_owner->image, 'https://via.placeholder.com')) {
            return $image_owner->image;
        }

        return asset('storage/'.ltrim($image_owner->image, '/'));
    }


    public function getImageUrlFromPath($path)
    {
        if (empty($path)) {
            return null;
        }
        if (str_starts_with($path, 'https://via.placeholder.com')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }

}
