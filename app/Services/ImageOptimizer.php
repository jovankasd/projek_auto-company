<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class ImageOptimizer
{
    /**
     * Optimalkan dan simpan gambar ke WebP (Quality 85, max dimension 2000px, strip EXIF).
     */
    public function optimizeAndStore(UploadedFile $file, string $directory = 'cars', ?string $filename = null): string
    {
        $filename = $filename ? Str::slug($filename) : Str::random(20);
        $targetFilename = $filename.'.webp';
        $storageDir = storage_path('app/public/'.trim($directory, '/'));

        if (! file_exists($storageDir)) {
            mkdir($storageDir, 0755, true);
        }

        $targetPath = $storageDir.'/'.$targetFilename;
        $converted = false;

        // Cek apakah ekstensi GD & dukungan WebP aktif
        if (extension_loaded('gd') && function_exists('imagewebp')) {
            $converted = $this->processWithGd($file->getRealPath(), $targetPath, 2000, 85) && file_exists($targetPath);
        }

        if (! $converted) {
            // Fallback aman jika GD/WebP belum aktif atau gagal mengonversi (prioritaskan finfo extension)
            $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'png');
            if (! in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $extension = 'png';
            }

            $targetFilename = $filename.'.'.$extension;
            $targetPath = $storageDir.'/'.$targetFilename;

            if (! copy($file->getRealPath(), $targetPath)) {
                throw new \RuntimeException('Gagal menyimpan berkas gambar ke penyimpanan publik.');
            }
        }

        return 'storage/'.trim($directory, '/').'/'.$targetFilename;
    }

    /**
     * Buat thumbnail dengan ukuran spesifik.
     */
    public function createThumbnail(string $sourcePath, string $targetPath, int $width = 400, int $quality = 85): bool
    {
        if (! extension_loaded('gd') || ! file_exists($sourcePath)) {
            return false;
        }

        return $this->processWithGd($sourcePath, $targetPath, $width, $quality);
    }

    /**
     * Memproses gambar dengan GD: resize max dimension, strip EXIF, convert WebP.
     */
    protected function processWithGd(string $sourcePath, string $targetPath, int $maxDimension = 2000, int $quality = 85): bool
    {
        $info = @getimagesize($sourcePath);
        if ($info === false || $info[0] > 8000 || $info[1] > 8000) {
            return false;
        }

        $content = file_get_contents($sourcePath);
        if ($content === false) {
            return false;
        }

        $image = @imagecreatefromstring($content);
        if (! $image) {
            return false;
        }

        try {
            // Konversi palette/indexed PNG ke truecolor agar imagewebp() tidak memicu ErrorException
            if (! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            // Pertahankan transparansi PNG / WebP
            imagealphablending($image, true);
            imagesavealpha($image, true);

            $width = imagesx($image);
            $height = imagesy($image);

            if ($width > $maxDimension || $height > $maxDimension) {
                if ($width >= $height) {
                    $newWidth = $maxDimension;
                    $newHeight = (int) round(($height / $width) * $maxDimension);
                } else {
                    $newHeight = $maxDimension;
                    $newWidth = (int) round(($width / $height) * $maxDimension);
                }

                $resized = imagescale($image, $newWidth, $newHeight);
                if ($resized !== false) {
                    imagedestroy($image);
                    $image = $resized;
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                }
            }

            return @imagewebp($image, $targetPath, $quality);
        } catch (\Throwable) {
            return false;
        } finally {
            imagedestroy($image);
        }
    }
}
