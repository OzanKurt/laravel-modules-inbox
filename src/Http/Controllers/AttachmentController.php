<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Requests\UploadAttachmentRequest;
use Kurt\Modules\Inbox\Http\Resources\AttachmentResource;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\AttachmentStore;
use Kurt\Modules\Inbox\Support\InboxManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

final class AttachmentController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(
        private readonly InboxManager $inbox,
        private readonly AttachmentStore $store,
    ) {}

    public function store(UploadAttachmentRequest $request, Draft $draft): JsonResponse
    {
        $this->authorizeOrNotFound('inbox.attachment.upload', $draft);

        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $media = $this->inbox->attach($this->inboxUser($request), $draft, $file);

        return $this->respondCreated(AttachmentResource::make($media));
    }

    public function destroy(Request $request, Draft $draft, int $media): JsonResponse
    {
        $this->authorizeOrNotFound('inbox.attachment.delete', $draft);

        $file = $this->store->find($media);
        abort_if($file === null || (string) $file->model_id !== (string) $draft->getKey(), 404);

        $this->inbox->detach($this->inboxUser($request), $draft, $file);

        return $this->respondNoContent();
    }

    /**
     * Download through authorisation. Always served as an attachment with
     * nosniff and a sandbox CSP, so a file can never run as a page on the
     * app's origin. Local disks get HTTP range support from BinaryFileResponse.
     */
    public function show(int $media): Response
    {
        $file = $this->store->find($media);
        abort_if($file === null, 404);

        $message = Message::query()->find($file->model_id);
        abort_if($message === null, 404);

        // 404 rather than 403, so ids of other people's files are not confirmed.
        abort_unless(Gate::allows('inbox.attachment.download', $message), 404);

        $headers = [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ];

        if ($file->getDiskDriverName() === 'local') {
            $response = new BinaryFileResponse($file->getPath(), 200, $headers, false);
            $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->name, $this->asciiName($file->name));

            return $response;
        }

        // shortcut: remote disks stream the whole file without range support;
        // add a seekable range reader if large media on S3 needs seeking.
        return Storage::disk($file->disk)->download($file->getPathRelativeToRoot(), $file->name, $headers);
    }

    private function asciiName(string $name): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7E]/', '_', $name);

        return str_replace(['/', '\\', '%'], '_', $ascii);
    }
}
