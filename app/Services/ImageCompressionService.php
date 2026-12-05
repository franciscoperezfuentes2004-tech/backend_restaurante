<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Throwable;

class ImageCompressionService
{
    public static function currentSucursalId(): int
    {
        if (app()->bound('current_sucursal_id')) {
            return (int) app('current_sucursal_id');
        }
        $user = auth()->user();
        if ($user && !empty($user->sucursal_id)) {
            return (int) $user->sucursal_id;
        }
        return 1;
    }

    public static function sucursalFolder(string $folder): string
    {
        return 'sucursal_' . self::currentSucursalId() . '/' . trim($folder, '/');
    }

    /**
     * Comprime y redimensiona una imagen subida, convirtiéndola al formato WebP.
     *
     * @param UploadedFile|string $file Archivo subido o ruta del archivo
     * @param string $folder Carpeta destino dentro de storage/app/public (ej: 'dishes', 'categories', 'logos')
     * @param int $maxWidth Ancho máximo permitido en píxeles (default: 800px)
     * @param int $quality Calidad de compresión WebP (default: 75%)
     * @param string $prefix Prefijo para el nombre único del archivo
     * @return array{path: string, url: string, filename: string}
     */
    public static function compressAndStore(
        UploadedFile|string $file,
        string $folder = 'dishes',
        int $maxWidth = 800,
        int $quality = 75,
        string $prefix = 'img_'
    ): array {
        $folder = trim($folder, '/');
        $folder = self::sucursalFolder($folder);
        $uniqueId = \Illuminate\Support\Str::uuid()->toString();

        try {
            // Instanciar ImageManager con driver GD
            $manager = new ImageManager(new GdDriver());

            // Decodificar la imagen recibida
            $image = $manager->decode($file);

            // Redimensionar manteniendo relación de aspecto sin sobre-escalar fotos pequeñas
            if ($image->width() > $maxWidth) {
                $image->scaleDown(width: $maxWidth);
            }

            // Codificar a formato WebP con la calidad deseada
            $encoded = $image->encodeUsingFileExtension('webp', quality: $quality);

            $filename = "{$uniqueId}.webp";
            $relativePath = "{$folder}/{$filename}";

            $disk = env('AWS_BUCKET') || config('filesystems.default') === 's3' ? 's3' : 'public';

            // Almacenar en el disco correspondiente (s3 o public)
            Storage::disk($disk)->put($relativePath, (string) $encoded);

            return [
                'path'     => $relativePath,
                'url'      => Storage::disk($disk)->url($relativePath),
                'filename' => $filename,
            ];
        } catch (Throwable $e) {
            Log::warning("ImageCompressionService: No se pudo comprimir la imagen con Intervention, usando fallback nativo. Error: " . $e->getMessage());

            // Fallback seguro: guardar el archivo directamente si es UploadedFile
            if ($file instanceof UploadedFile) {
                $disk = env('AWS_BUCKET') || config('filesystems.default') === 's3' ? 's3' : 'public';
                $path = $file->store($folder, $disk);
                return [
                    'path'     => $path,
                    'url'      => Storage::disk($disk)->url($path),
                    'filename' => basename($path),
                ];
            }

            throw $e;
        }
    }

    /**
     * Elimina una imagen previa del almacenamiento si pertenece al disco público o S3.
     *
     * @param string|null $imageUrl URL completa o relativa de la imagen previa
     * @param string $folder Carpeta donde debería residir (ej: 'dishes', 'categories')
     */
    public static function deleteOldImage(?string $imageUrl, string $folder = ''): bool
    {
        if (empty($imageUrl)) {
            return false;
        }

        try {
            $urlPath = (string) parse_url($imageUrl, PHP_URL_PATH);

            if (preg_match('#(?:^|/)(sucursal_(\d+))/#', $urlPath, $m)) {
                if ((int) $m[2] !== self::currentSucursalId()) {
                    Log::warning("ImageCompressionService: Intento de eliminar archivo de otra sucursal ({$imageUrl}) desde sucursal " . self::currentSucursalId());
                    return false;
                }

                $pos = strpos($urlPath, $m[1] . '/');
                $relativePath = $pos !== false ? substr($urlPath, $pos) : '';

                if (empty($relativePath) || str_contains($relativePath, '..')) {
                    return false;
                }

                try {
                    if (Storage::disk('s3')->exists($relativePath)) {
                        if (Storage::disk('s3')->delete($relativePath)) {
                            return true;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("ImageCompressionService: Error al eliminar en disco s3 ({$relativePath}): " . $e->getMessage());
                }

                try {
                    if (Storage::disk('public')->exists($relativePath)) {
                        if (Storage::disk('public')->delete($relativePath)) {
                            return true;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("ImageCompressionService: Error al eliminar en disco public ({$relativePath}): " . $e->getMessage());
                }

                return false;
            }

            $folder = trim($folder, '/');
            $needle = $folder ? "/storage/{$folder}/" : '/storage/';

            if (str_contains($imageUrl, $needle)) {
                $filename = basename(parse_url($imageUrl, PHP_URL_PATH));
                $relativePath = $folder ? "{$folder}/{$filename}" : $filename;

                if (Storage::disk('s3')->exists($relativePath)) {
                    return Storage::disk('s3')->delete($relativePath);
                }
                if (Storage::disk('public')->exists($relativePath)) {
                    return Storage::disk('public')->delete($relativePath);
                }
            } else {
                $parsedPath = parse_url($imageUrl, PHP_URL_PATH);
                if ($parsedPath) {
                    $filename = basename($parsedPath);
                    $relativePath = $folder ? "{$folder}/{$filename}" : $filename;
                    if (Storage::disk('s3')->exists($relativePath)) {
                        return Storage::disk('s3')->delete($relativePath);
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning("ImageCompressionService: Error al eliminar imagen previa ({$imageUrl}): " . $e->getMessage());
        }

        return false;
    }
}
