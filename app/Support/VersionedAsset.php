<?php

namespace App\Support;

class VersionedAsset
{
    public static function url(string $path): string
    {
        $publicPath = public_path($path);

        if (!is_file($publicPath)) {
            return asset($path);
        }

        $modifiedAt = filemtime($publicPath);

        return $modifiedAt === false
            ? asset($path)
            : asset($path) . '?v=' . $modifiedAt;
    }
}