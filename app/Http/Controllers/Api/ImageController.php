<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\ImageCompressionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageController extends Controller
{
    public function upload(Request $request)
    {
        $request->validate([
            'image'  => 'required_without:file|nullable|file|mimes:jpeg,jpg,png,webp,gif,svg|max:25600',
            'file'   => 'required_without:image|nullable|file|mimes:jpeg,jpg,png,webp,gif,svg|max:25600',
            'folder' => 'nullable|string',
        ], [
            'image.required_without' => 'El archivo de imagen es obligatorio.',
            'image.mimes'            => 'La imagen debe ser de tipo JPG, PNG, WebP, GIF o SVG.',
            'image.max'              => 'La imagen no debe superar los 25MB.',
            'file.mimes'             => 'La imagen debe ser de tipo JPG, PNG, WebP, GIF o SVG.',
            'file.max'               => 'La imagen no debe superar los 25MB.',
        ]);

        $file = $request->file('image') ?? $request->file('file');
        $folder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($request->folder ?? 'dishes')) ?: 'dishes';

        $path = $file->store(ImageCompressionService::sucursalFolder($folder), 's3');
        $imageUrl = Storage::disk('s3')->url($path);

        AuditLogger::log('IMAGE_UPLOADED', 'media', "Imagen subida exitosamente en carpeta '{$folder}': {$path}", $request->user(), 'info');

        return response()->json([
            'url'  => $imageUrl,
            'path' => $path,
        ], 201);
    }

    public function delete(Request $request)
    {
        $request->validate([
            'path' => 'required|string',
        ]);

        $path = $request->path;
        if (str_contains($path, '/storage/')) {
            $path = Str::after($path, '/storage/');
        }

        if (str_contains($path, '..')) {
            return response()->json(['message' => 'Ruta inválida.'], 422);
        }

        $current = ImageCompressionService::currentSucursalId();
        $normalizedPath = ltrim($path, '/');
        if (preg_match('#^sucursal_(\d+)/#', $normalizedPath, $m)) {
            if ((int) $m[1] !== $current) {
                return response()->json(['message' => 'No puedes eliminar archivos de otra sucursal.'], 403);
            }
        } elseif ($current !== 1) {
            return response()->json(['message' => 'No puedes eliminar archivos de otra sucursal.'], 403);
        }

        if (Storage::disk('s3')->exists($path)) {
            Storage::disk('s3')->delete($path);
            AuditLogger::log('IMAGE_DELETED', 'media', "Imagen eliminada de S3: {$path}", $request->user(), 'info');
        } elseif (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
            AuditLogger::log('IMAGE_DELETED', 'media', "Imagen eliminada: {$path}", $request->user(), 'info');
        }

        return response()->json(['message' => 'Imagen eliminada correctamente']);
    }
}
