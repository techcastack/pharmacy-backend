<?php

namespace App\Helpers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

trait HasUploader
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'csv', 'xlsx', 'xls'];

    private function sanitizeExtension($file): string
    {
        $ext = strtolower((string) $file->guessExtension() ?: $file->getClientOriginalExtension());
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $clientExt = strtolower((string) $file->getClientOriginalExtension());
            if (! in_array($clientExt, self::ALLOWED_EXTENSIONS, true)) {
                throw new \InvalidArgumentException(__('Unsupported or unsafe file type uploaded.'));
            }
            return $clientExt;
        }
        return $ext;
    }

    private function upload(Request $request, $input, $oldFile = null, $disk = null)
    {
        $file = $request->file($input);
        $ext = $this->sanitizeExtension($file);
        $filename = now()->timestamp.'-'.rand(1, 1000).'.'.$ext;

        $path = 'uploads/' . date('y') . '/' . date('m') . '/';
        $filePath = $path.$filename;

        if($oldFile) {
            if (file_exists($oldFile)) {
                Storage::delete($oldFile);
            }
        }

        Storage::disk($disk ?? config('filesystems.default'))->put($filePath, file_get_contents($file));
        return $filePath;
    }

    private function uploadWithFileName(Request $request, $input, $oldFile = null, $disk = null)
    {
        $file = $request->file($input);
        $ext = $this->sanitizeExtension($file);
        $base = pathinfo(basename((string) $file->getClientOriginalName()), PATHINFO_FILENAME);
        $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', $base) ?: 'file';
        $filename = $safeBase.'.'.$ext;

        $path = 'files/';
        $filePath = $path.$filename;

        if($oldFile) {
            if (file_exists($oldFile)) {
                Storage::delete($oldFile);
            }
        }

        Storage::disk($disk ?? config('filesystems.default'))->put($filePath, file_get_contents($file));
        return $filePath;
    }

    private function multipleUpload(Request $request, $input, $oldFiles = [], $disk = null)
    {
         $uploadedFiles = [];

        foreach ($request->file($input) as $file) {
            $ext = $this->sanitizeExtension($file);
            $filename = now()->timestamp . '_' . uniqid() . '.' . $ext;

            $path = 'uploads/' . date('y') . '/' . date('m') . '/';
            $filePath = $path . $filename;

            foreach ($oldFiles as $oldFile) {
                if (file_exists($oldFile)) {
                    Storage::delete($oldFile);
                }
            }

            Storage::disk($disk ?? config('filesystems.default'))->put($filePath, file_get_contents($file));
            $uploadedFiles[] = $filePath;
        }

        return $uploadedFiles;
    }

}
