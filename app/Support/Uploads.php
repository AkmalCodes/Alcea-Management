<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Photos (items, disposal proof) saved under public/uploads so they are served directly. */
class Uploads
{
    public const ITEMS = 'uploads/items';
    public const PROOFS = 'uploads/proofs';

    public static function store(UploadedFile $file, string $folder = self::ITEMS): string
    {
        File::ensureDirectoryExists(public_path($folder));
        // Random name: time() alone clashed when two photos were saved in the same second.
        $name = Str::random(20).'.'.$file->extension();
        $file->move(public_path($folder), $name);

        return $folder.'/'.$name;
    }

    public static function delete(?string $path): void
    {
        // Only ever delete inside the upload folders.
        if ($path && (str_starts_with($path, self::ITEMS.'/') || str_starts_with($path, self::PROOFS.'/'))) {
            File::delete(public_path($path));
        }
    }
}
