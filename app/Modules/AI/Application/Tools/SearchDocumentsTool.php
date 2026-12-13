<?php

namespace App\Modules\AI\Application\Tools;

use App\Models\File;
use App\Models\User;
use App\Models\UserAttachment;
use App\Modules\AI\Application\Services\ContextService;
use App\Modules\Archive\Application\Actions\GetFileDetailsAction;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Users\Application\Actions\GetAllUserAttachmentsAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Tools\Request;

class SearchDocumentsTool extends AbstractReadOnlyTool
{
    private const TEXT_EXTENSIONS = ['txt', 'md', 'csv', 'json', 'xml', 'log', 'html', 'htm', 'yaml', 'yml'];

    public function __construct(
        private readonly ListFilesAction $listFilesAction,
        private readonly GetFileDetailsAction $getFileDetailsAction,
        private readonly GetAllUserAttachmentsAction $getAllUserAttachmentsAction,
        private readonly ArchiveCloudStorageInterface $archiveCloudStorage,
        private readonly ContextService $contextService,
    ) {}

    public function name(): string
    {
        return 'search_documents';
    }

    public function description(): string
    {
        return 'Search archive documents and user attachments, or read an excerpt from a specific plain-text archive file (when file_id and read_content=true are passed). Enforces archive.view, user-attachments.view, and department scoping.';
    }

    public function isAvailableFor(User $actor): bool
    {
        return $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)
            || $this->hasPermission($actor, SystemPermission::USER_ATTACHMENTS_VIEW);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()
                ->max(100)
                ->description('Document or attachment name search query.'),
            'source' => $schema->string()
                ->enum(['all', 'archive', 'user_attachments'])
                ->description('Where to search: all, archive, or user_attachments.'),
            'extension' => $schema->string()
                ->max(20)
                ->description('Optional archive file extension filter (e.g. pdf, txt, csv).'),
            'file_id' => $schema->integer()
                ->min(1)
                ->description('Optional specific archive file ID to inspect or read text excerpt from.'),
            'read_content' => $schema->boolean()
                ->description('When true with file_id, safely reads a bounded plain-text excerpt if the file is text-based.'),
            'per_page' => $schema->integer()
                ->min(1)
                ->max(15)
                ->description('Maximum documents per source (1-15, default 10).'),
        ];
    }

    public function handle(Request $request): string
    {
        return $this->executeSafely(
            $request,
            [
                'query' => ['nullable', 'string', 'max:100'],
                'source' => ['nullable', 'string', Rule::in(['all', 'archive', 'user_attachments'])],
                'extension' => ['nullable', 'string', 'max:20'],
                'file_id' => ['nullable', 'integer', 'min:1'],
                'read_content' => ['nullable', 'boolean'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:15'],
            ],
            function (User $actor) use ($request): array {
                if (isset($request['file_id'])) {
                    return $this->inspectSpecificFile(
                        actor: $actor,
                        fileId: (int) $request['file_id'],
                        readContent: (bool) ($request['read_content'] ?? false),
                    );
                }

                $source = (string) ($request['source'] ?? 'all');
                $query = isset($request['query']) && trim((string) $request['query']) !== ''
                    ? trim((string) $request['query'])
                    : null;
                $extension = isset($request['extension']) && trim((string) $request['extension']) !== ''
                    ? ltrim(strtolower(trim((string) $request['extension'])), '.')
                    : null;
                $perPage = $this->clampPerPage($request['per_page'] ?? null, 10, 15);

                $results = [];

                if (in_array($source, ['all', 'archive'], true)) {
                    if ($this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
                        $files = $this->listFilesAction->execute(FileFilterDTO::fromArray([
                            'search' => $query,
                            'extension' => $extension,
                            'per_page' => $perPage,
                        ]), $actor);

                        $results['archive_files'] = collect($files->items())->map(static fn (File $file): array => [
                            'id' => (int) $file->id,
                            'original_name' => (string) $file->original_name,
                            'extension' => $file->extension,
                            'mime_type' => $file->mime_type,
                            'size_bytes' => (int) $file->size,
                            'status' => (string) $file->status,
                            'folder_name' => $file->folder?->name,
                            'department_id' => $file->folder?->department_id,
                            'created_at' => $file->created_at?->toISOString(),
                        ])->values()->all();
                    } elseif ($source === 'archive') {
                        return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
                    }
                }

                if (in_array($source, ['all', 'user_attachments'], true)) {
                    if ($this->hasPermission($actor, SystemPermission::USER_ATTACHMENTS_VIEW)) {
                        $attachments = $this->getAllUserAttachmentsAction->execute($query, null, $perPage);

                        $results['user_attachments'] = collect($attachments->items())->map(static fn (UserAttachment $attachment): array => [
                            'id' => (int) $attachment->id,
                            'name' => (string) $attachment->name,
                            'user_id' => (int) $attachment->user_id,
                            'user_name' => $attachment->user?->name,
                            'uploaded_by_name' => $attachment->uploader?->name,
                            'created_at' => $attachment->created_at?->toISOString(),
                        ])->values()->all();
                    } elseif ($source === 'user_attachments') {
                        return json_decode($this->permissionDenied(SystemPermission::USER_ATTACHMENTS_VIEW), true);
                    }
                }

                if ($results === []) {
                    return [
                        'ok' => false,
                        'error' => 'ليس لديك صلاحية البحث في المستندات أو المرفقات.',
                    ];
                }

                return $results;
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectSpecificFile(User $actor, int $fileId, bool $readContent): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        $file = $this->getFileDetailsAction->execute($fileId, $actor);

        $payload = [
            'file' => [
                'id' => (int) $file->id,
                'original_name' => (string) $file->original_name,
                'extension' => $file->extension,
                'mime_type' => $file->mime_type,
                'size_bytes' => (int) $file->size,
                'status' => (string) $file->status,
                'folder_id' => (int) $file->folder_id,
                'folder_name' => $file->folder?->name,
                'uploader_name' => $file->uploader?->name,
                'created_at' => $file->created_at?->toISOString(),
            ],
        ];

        if (! $readContent) {
            return $payload;
        }

        if ($file->status !== File::STATUS_UPLOADED) {
            $payload['content_note'] = 'الملف لم يكتمل رفعه بعد.';

            return $payload;
        }

        $ext = strtolower((string) ($file->extension ?? ''));
        $mime = strtolower((string) ($file->mime_type ?? ''));
        $isPlainText = in_array($ext, self::TEXT_EXTENSIONS, true) || str_starts_with($mime, 'text/');

        if (! $isPlainText) {
            $payload['content_note'] = 'قراءة المحتوى النصي المباشر متاحة حاليًا للملفات النصية فقط (مثل txt, md, csv, json, xml, log).';

            return $payload;
        }

        if ((int) $file->size > 262144) {
            $payload['content_note'] = 'حجم الملف يتجاوز الحد المسموح لقراءته مباشرة (256 KB).';

            return $payload;
        }

        $contents = $this->archiveCloudStorage->getObjectContents((string) $file->storage_key);

        if ($contents === null) {
            $payload['content_note'] = 'تعذر قراءة محتوى الملف من التخزين.';

            return $payload;
        }

        $payload['untrusted_excerpt'] = $this->contextService->wrapUntrustedText($contents, 6000);

        return $payload;
    }
}
