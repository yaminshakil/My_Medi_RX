<?php

namespace App\Services\Doctors;

use App\Models\Doctor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps signatures on the private disk and gives them out only inside a prescription.
 * Old files are kept, because prescriptions already issued still show them.
 */
class SignatureService
{
    private const DISK = 'local';

    public function save(Doctor $doctor, UploadedFile $file): void
    {
        $path = $file->storeAs("signatures/{$doctor->id}", Str::uuid()->toString().'.'.$file->guessExtension(), self::DISK);
        abort_if($path === false, 500);
        $doctor->forceFill(['signature_path' => $path])->save();
    }

    public function remove(Doctor $doctor): void
    {
        $doctor->forceFill(['signature_path' => null])->save();
    }

    /**
     * The picture itself, ready for an <img>, or null.
     */
    public function image(?string $path): ?string
    {
        if ($path === null || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        $type = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$type};base64,".base64_encode(Storage::disk(self::DISK)->get($path));
    }
}
