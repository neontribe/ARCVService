<?php

namespace Tests\Unit\Support;

use App\Support\VersionedAsset;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VersionedAssetTest extends TestCase
{
    #[Test]
    public function existing_public_assets_include_the_modification_time(): void
    {
        $path = 'store/css/main.css';

        $this->assertSame(
            asset($path) . '?v=' . filemtime(public_path($path)),
            VersionedAsset::url($path),
        );
    }

    #[Test]
    public function missing_public_assets_are_returned_without_a_version(): void
    {
        $path = 'missing-versioned-asset.css';

        $this->assertSame(asset($path), VersionedAsset::url($path));
    }
}