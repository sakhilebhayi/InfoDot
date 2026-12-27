<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\Attachments\AttachmentService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploads and downloads for R-15 attachments. The composer widget posts one file at a time to store() and removes a
 * pending upload with destroy(); show() and thumb() are the only way a stored file reaches a browser — after
 * AttachmentService has said this viewer may see the content the file belongs to. Video needs HTTP Range (seeking),
 * so show() answers 206 for range requests.
 */
class AttachmentController extends Controller
{
    public function __construct(private readonly AttachmentService $service) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        $attachment = $this->service->upload($request->user(), $request->file('file'));

        return response()->json([
            'uuid' => $attachment->uuid,
            'kind' => $attachment->kind,
            'name' => $attachment->name,
            'size' => $attachment->size,
            'url' => route('attachments.show', $attachment),
            'thumb' => $attachment->thumb_path ? route('attachments.thumb', $attachment) : null,
        ], 201);
    }

    /** Remove a pending upload (owner only, not yet part of any content — bound files live and die with their content). */
    public function destroy(Request $request, Attachment $attachment): Response
    {
        abort_unless($attachment->user_id === $request->user()->id && ! $attachment->isBound(), 404);

        $attachment->delete();

        return response()->noContent();
    }

    public function show(Request $request, Attachment $attachment): Response
    {
        $this->authorizeView($request, $attachment);

        // Images and PDFs preview inline; everything may also be fetched as a download.
        $inline = ! $request->boolean('download') && in_array($attachment->kind, [Attachment::IMAGE, Attachment::PDF, Attachment::VIDEO], true);

        return $this->stream($request, $attachment->path, $attachment->mime, $attachment->name, $inline);
    }

    public function thumb(Request $request, Attachment $attachment): Response
    {
        $this->authorizeView($request, $attachment);
        abort_if($attachment->thumb_path === null, 404);

        return $this->stream($request, $attachment->thumb_path, 'image/jpeg', 'thumb.jpg', true);
    }

    /**
     * Hidden files answer 404 so their existence is not confirmed. A signed-out visitor is sent to
     * sign in instead, exactly as before the door opened for public business branding.
     */
    private function authorizeView(Request $request, Attachment $attachment): void
    {
        if ($this->service->canView($request->user(), $attachment)) {
            return;
        }

        if ($request->user() === null) {
            throw new HttpResponseException(redirect()->guest(route('login')));
        }

        abort(404);
    }

    /**
     * Stream a file from the private disk, honouring a single-range Range header (native video players seek with it).
     * Every response carries nosniff plus a sandboxing CSP so nothing a person uploaded can run as part of InfoDot.
     */
    private function stream(Request $request, string $path, string $mime, string $name, bool $inline): Response
    {
        $disk = Storage::disk(Attachment::DISK);
        abort_unless($disk->exists($path), 404);

        $size = $disk->size($path);
        $range = $this->byteRange($request, $size);

        if ($range === null) {
            return response('', 416, ['Content-Range' => 'bytes */'.$size]);
        }

        [$start, $end, $status] = $range;

        $headers = $this->headers($mime, $name, $inline, $start, $end, $size, $status === 206);

        return new StreamedResponse(function () use ($disk, $path, $start, $end) {
            $stream = $disk->readStream($path);
            if ($stream === null) {
                return;
            }

            fseek($stream, $start);
            $left = $end - $start + 1;

            while ($left > 0 && ! feof($stream)) {
                $chunk = fread($stream, (int) min(65536, $left));
                if ($chunk === false) {
                    break;
                }
                echo $chunk;
                $left -= strlen($chunk);
            }

            fclose($stream);
        }, $status, $headers);
    }

    /**
     * The bytes to send for a single-range Range header: [start, end, status]. A header that is not one range of the
     * form "bytes=a-b", "bytes=a-" or "bytes=-n" asks for the whole file (200); a range that starts past the end
     * cannot be satisfied (null).
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private function byteRange(Request $request, int $size): ?array
    {
        $start = 0;
        $end = $size - 1;
        $status = 200;

        $range = (string) $request->header('Range', '');
        if ($size > 0 && preg_match('/\Abytes=(\d*)-(\d*)\z/', trim($range), $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') { // suffix form: the last N bytes
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $end : min($end, (int) $m[2]);
            }

            if ($start > $end || $start >= $size) {
                return null;
            }

            $status = 206;
        }

        return [$start, $end, $status];
    }

    /**
     * The headers every streamed file carries. Anything that could act as a document is locked down; the browsers'
     * own PDF viewers refuse to render under a sandbox directive, so inline PDFs rely on the viewer's sandbox instead.
     *
     * @return array<string, string>
     */
    private function headers(string $mime, string $name, bool $inline, int $start, int $end, int $size, bool $partial): array
    {
        $headers = [
            'Content-Type' => $mime,
            'Content-Length' => (string) ($end - $start + 1),
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ];

        if ($mime !== 'application/pdf' || ! $inline) {
            $headers['Content-Security-Policy'] = "sandbox; default-src 'none'";
        }

        if ($partial) {
            $headers['Content-Range'] = 'bytes '.$start.'-'.$end.'/'.$size;
        }

        return $headers;
    }
}
