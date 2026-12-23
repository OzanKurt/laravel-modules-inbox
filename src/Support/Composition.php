<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Kurt\Modules\Inbox\Enums\BodyFormat;

/**
 * What a user writes: addressees, subject, body, format, idempotency token and
 * new files. Built from validated input; never from a raw request.
 */
final readonly class Composition
{
    /**
     * @param  list<int|string>  $to
     * @param  list<int|string>  $cc
     * @param  list<int|string>  $bcc
     * @param  list<UploadedFile>  $attachments
     */
    public function __construct(
        public array $to = [],
        public array $cc = [],
        public array $bcc = [],
        public string $subject = '',
        public string $body = '',
        public ?BodyFormat $format = null,
        public ?string $clientToken = null,
        public array $attachments = [],
    ) {}

    /**
     * @param  self|array<string, mixed>  $data
     */
    public static function from(self|array $data): self
    {
        if ($data instanceof self) {
            return $data;
        }

        $format = $data['format'] ?? null;
        $token = $data['client_token'] ?? null;
        $files = $data['attachments'] ?? [];

        return new self(
            to: self::ids($data['to'] ?? []),
            cc: self::ids($data['cc'] ?? []),
            bcc: self::ids($data['bcc'] ?? []),
            subject: is_string($data['subject'] ?? null) ? $data['subject'] : '',
            body: is_string($data['body'] ?? null) ? $data['body'] : '',
            format: $format instanceof BodyFormat ? $format : (is_string($format) ? BodyFormat::tryFrom($format) : null),
            clientToken: is_string($token) && $token !== '' ? $token : null,
            attachments: array_values(array_filter(is_array($files) ? $files : [], fn ($f): bool => $f instanceof UploadedFile)),
        );
    }

    /**
     * All addressees by role, deduplicated with priority to over cc over bcc,
     * so nobody is both a visible recipient and a bcc.
     *
     * @return array<string, string> user id => recipient type
     */
    public function addressees(): array
    {
        $result = [];

        foreach (['bcc' => $this->bcc, 'cc' => $this->cc, 'to' => $this->to] as $type => $ids) {
            foreach ($ids as $id) {
                $result[(string) $id] = $type;
            }
        }

        return $result;
    }

    /**
     * @return list<int|string>
     */
    private static function ids(mixed $value): array
    {
        $ids = [];

        foreach (is_array($value) ? $value : [$value] as $item) {
            $id = $item instanceof Model ? $item->getKey() : $item;

            if (is_int($id) || (is_string($id) && $id !== '')) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
