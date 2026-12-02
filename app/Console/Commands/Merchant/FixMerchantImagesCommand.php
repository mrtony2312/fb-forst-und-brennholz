<?php

namespace App\Console\Commands\Merchant;

use App\Models\ProductImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Normalize product media for Google Merchant Center image_link processing:
 * add missing extensions, convert WebP to JPEG, and upscale tiny images.
 */
class FixMerchantImagesCommand extends Command
{
    protected $signature = 'merchant:fix-images
        {--dry-run : Preview changes without writing files or DB}
        {--min-side=600 : Upscale images whose shortest side is below this size}';

    protected $description = 'Fix extension-less / WebP / tiny product images that block Google Merchant image processing.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $minSide = max(100, (int) $this->option('min-side'));
        $renamed = 0;
        $converted = 0;
        $upscaled = 0;
        $pathUpdates = 0;

        $map = []; // old relative media path => new relative media path

        $files = File::allFiles(public_path('media'));
        foreach ($files as $file) {
            $abs = $file->getPathname();
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            $ext = strtolower($file->getExtension());

            if ($ext === 'json') {
                continue;
            }

            $mime = @mime_content_type($abs) ?: '';
            if (! str_starts_with($mime, 'image/')) {
                continue;
            }

            $targetAbs = $abs;
            $targetRel = $rel;
            $changedFile = false;

            // 1) Extension-less or wrong extension → proper .jpg/.png
            $wantedExt = match (true) {
                str_contains($mime, 'png') => 'png',
                str_contains($mime, 'gif') => 'gif',
                str_contains($mime, 'webp') => 'jpg', // convert webp below
                default => 'jpg',
            };

            if ($ext === '' || ($ext === 'webp')) {
                $newAbs = $ext === ''
                    ? $abs.'.'.$wantedExt
                    : preg_replace('/\.webp$/i', '.'.$wantedExt, $abs);
                $newRel = $ext === ''
                    ? $rel.'.'.$wantedExt
                    : preg_replace('/\.webp$/i', '.'.$wantedExt, $rel);

                if ($ext === 'webp') {
                    if (! $dry) {
                        $this->convertWebpToJpeg($abs, $newAbs);
                        @unlink($abs);
                    }
                    $converted++;
                } else {
                    if (! $dry) {
                        rename($abs, $newAbs);
                    }
                    $renamed++;
                }

                $targetAbs = $newAbs;
                $targetRel = $newRel;
                $changedFile = true;
                $map[$rel] = $newRel;
            }

            // 2) Upscale tiny images (Google Shopping prefers >= ~250–600px)
            if (! $dry && is_file($targetAbs)) {
                if ($this->upscaleIfNeeded($targetAbs, $minSide)) {
                    $upscaled++;
                    $changedFile = true;
                }
            } elseif ($dry && is_file($abs)) {
                $info = @getimagesize($abs);
                if ($info && min((int) $info[0], (int) $info[1]) < $minSide) {
                    $upscaled++;
                }
            }

            if ($changedFile && ! isset($map[$rel])) {
                $map[$rel] = $targetRel;
            }
        }

        // 3) Update product_images.path (+ seed JSON) for renamed/converted files
        foreach (ProductImage::query()->orderBy('id')->cursor() as $image) {
            $oldPath = (string) $image->path;
            $mediaRel = preg_replace('#^assets/images/#', '', $oldPath);
            $mediaRel = ltrim(str_replace('\\', '/', (string) $mediaRel), '/');

            if (! isset($map[$mediaRel])) {
                continue;
            }

            $newPath = 'assets/images/'.$map[$mediaRel];
            if ($newPath === $oldPath) {
                continue;
            }

            $pathUpdates++;
            if (! $dry) {
                $image->forceFill(['path' => $newPath])->save();
            }
        }

        if (! $dry && $map !== []) {
            $this->rewriteSeedJson($map);
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['renamed (added extension)', $renamed],
                ['converted webp→jpg', $converted],
                ['upscaled (< '.$minSide.'px)', $upscaled],
                ['product_images rows updated', $pathUpdates],
                ['mode', $dry ? 'dry-run' : 'applied'],
            ]
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $map
     */
    private function rewriteSeedJson(array $map): void
    {
        foreach (['products.json', 'stoves.json'] as $file) {
            $path = database_path('data/'.$file);
            if (! is_file($path)) {
                continue;
            }

            $raw = file_get_contents($path);
            if ($raw === false) {
                continue;
            }

            $updated = $raw;
            foreach ($map as $from => $to) {
                $updated = str_replace(
                    ['assets/images/'.$from, '/media/'.$from],
                    ['assets/images/'.$to, '/media/'.$to],
                    $updated
                );
            }

            if ($updated !== $raw) {
                file_put_contents($path, $updated);
                $this->info("Updated seed data: {$file}");
            }
        }
    }

    private function convertWebpToJpeg(string $from, string $to): void
    {
        $src = @imagecreatefromwebp($from);
        if ($src === false) {
            // Fallback: keep bytes with new name if decode fails.
            copy($from, $to);

            return;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $w, $h, $white);
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        imagejpeg($dst, $to, 90);
        imagedestroy($src);
        imagedestroy($dst);
    }

    private function upscaleIfNeeded(string $abs, int $minSide): bool
    {
        $info = @getimagesize($abs);
        if ($info === false) {
            return false;
        }

        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if ($w < 1 || $h < 1 || min($w, $h) >= $minSide) {
            return false;
        }

        $scale = $minSide / min($w, $h);
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($abs),
            IMAGETYPE_PNG => @imagecreatefrompng($abs),
            IMAGETYPE_GIF => @imagecreatefromgif($abs),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($abs) : false,
            default => false,
        };

        if ($src === false) {
            return false;
        }

        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $ok = match ($info[2]) {
            IMAGETYPE_PNG => imagepng($dst, $abs),
            IMAGETYPE_GIF => imagegif($dst, $abs),
            default => imagejpeg($dst, $abs, 90),
        };

        imagedestroy($src);
        imagedestroy($dst);

        return (bool) $ok;
    }
}
