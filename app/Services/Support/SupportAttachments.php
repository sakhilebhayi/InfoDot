<?php

namespace App\Services\Support;

use App\Models\SupportAttachment;
use App\Models\SupportEnquiry;
use App\Models\SupportMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Files sent with an enquiry. The extension must be on the list AND the bytes must really be that kind of file; the name the person gave is kept
 * only to show, never to store. Files go on the private disk under a random name and leave only through an authorised download.
 */
final class SupportAttachments
{
    /** @param  array<int, mixed>  $files */
    public function problems(array $files): ?string
    {
        $files = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile));
        $max = (int) config('support.attachments.max_files', 3);

        if (count($files) > $max) {
            return "Attach up to {$max} files.";
        }

        foreach ($files as $file) {
            if (! $file->isValid()) {
                return 'One of the files did not upload. Try attaching it again.';
            }
            if ($file->getSize() > (int) config('support.attachments.max_kb', 5120) * 1024) {
                return $file->getClientOriginalName().' is larger than '.((int) config('support.attachments.max_kb', 5120) / 1024).' MB.';
            }
            if (! $this->looksRight($file)) {
                return $file->getClientOriginalName().' is not a kind of file we accept. Use a picture (PNG, JPG, WebP), a PDF or a plain text file.';
            }
        }

        return null;
    }

    /** @param  array<int, mixed>  $files @return list<SupportAttachment> */
    public function store(SupportEnquiry $enquiry, array $files, ?SupportMessage $message = null): array
    {
        $saved = [];

        foreach (array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile)) as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            $stored = Str::lower(Str::random(40)).'.'.$extension;
            Storage::disk('local')->putFileAs('support', $file, $stored);

            $saved[] = SupportAttachment::create([
                'support_enquiry_id' => $enquiry->id,
                'support_message_id' => $message?->id,
                'original_name' => $this->cleanName($file->getClientOriginalName()),
                'stored_name' => $stored,
                'mime' => (string) ($this->detect($file) ?? 'application/octet-stream'),
                'size' => (int) $file->getSize(),
                'sha256' => (string) hash_file('sha256', $file->getRealPath()),
            ]);
        }

        return $saved;
    }

    private function looksRight(UploadedFile $file): bool
    {
        $allowed = (array) config('support.attachments.types', []);
        $extension = strtolower($file->getClientOriginalExtension());

        if (! isset($allowed[$extension])) {
            return false;
        }

        $mime = $this->detect($file);

        if ($mime === null || ! in_array($mime, $allowed[$extension], true)) {
            return false;
        }

        if ($extension === 'txt') {
            // text means text: no NUL bytes in the first part of the file
            return ! str_contains((string) file_get_contents($file->getRealPath(), false, null, 0, 4096), "\0");
        }

        return true;
    }

    private function detect(UploadedFile $file): ?string
    {
        $info = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $info->file($file->getRealPath());

        return is_string($mime) ? $mime : null;
    }

    /** What the person called the file, made safe to print and to put in a header. */
    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[^\p{L}\p{N}\.\-_ ()]+/u', '_', basename($name)));

        return mb_substr($name !== '' ? $name : 'attachment', 0, 120);
    }
}
