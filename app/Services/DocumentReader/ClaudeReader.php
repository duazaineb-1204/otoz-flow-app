<?php

namespace App\Services\DocumentReader;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads a document with the Claude API: the file goes to Claude as an
 * image or PDF block, and Claude answers with JSON for the fields Scan &
 * Fill knows, each with how sure it is.
 *
 * Privacy: the document is sent to the Claude API (see README). Neither
 * the API key nor the document or its contents are ever logged.
 */
class ClaudeReader implements DocumentReader
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** What each document type is, so the model knows where to look. */
    private const DOCUMENTS = [
        'export_certificate' => 'a Japanese export certificate (輸出抹消仮登録証明書 / 輸出予定届出証明書)',
        'inspection_certificate' => 'a pre-export inspection certificate (for example JEVIC, QISJ, EAA or ATJ)',
        'auction_sheet' => 'a Japanese car auction sheet (オークション出品票)',
        'copy_bl' => 'a copy of an ocean bill of lading (B/L)',
    ];

    /** What each field means, in words the model can match on the page. */
    private const FIELDS = [
        'export_cert.issue_ec_date' => 'date the export certificate was issued',
        'export_cert.ec_expiry_date' => 'date the export certificate expires (有効期限)',
        'insp_ship.inspection_date' => 'date the car was inspected',
        'insp_ship.ic_issue_date' => 'date the inspection certificate was issued',
        'car.lot_no' => 'auction lot number (出品番号)',
        'car.pos_no' => 'auction position / corner number, if shown',
        'forwarder.vessel_name' => 'name of the ship (vessel), without the voyage number',
        'forwarder.etd' => 'estimated or actual departure date from the port of loading',
        'forwarder.eta' => 'estimated arrival date at the port of discharge',
    ];

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $model,
    ) {}

    public function name(): string
    {
        return 'claude';
    }

    public function read(UploadedFile $file, string $type, array $fields): array
    {
        if (blank($this->apiKey)) {
            throw new DocumentReaderException(DocumentReaderException::NOT_CONFIGURED);
        }

        return $this->clean(json_decode($this->ask($file, $type, $fields), true), $fields);
    }

    /**
     * One Messages API call; returns Claude's JSON answer as text.
     *
     * @param  array<string, string>  $fields
     *
     * @throws DocumentReaderException
     */
    protected function ask(UploadedFile $file, string $type, array $fields): string
    {
        try {
            $message = (new Client(apiKey: $this->apiKey, requestOptions: ['timeout' => 90, 'maxRetries' => 1]))->messages->create(
                model: filled($this->model) ? $this->model : self::DEFAULT_MODEL,
                maxTokens: 4000,
                system: 'You read vehicle export documents and copy values exactly as printed. '
                    .'Never guess: if a field is not on the document, leave it out. '
                    .'Write dates as YYYY-MM-DD (convert Japanese era dates such as 令和7年 to the Western year). '
                    .'Give each value a confidence from 0 to 1: below 0.8 when the print is unclear, '
                    .'handwritten, cut off, or you had to choose between readings.',
                messages: [[
                    'role' => 'user',
                    'content' => [
                        $this->documentBlock($file),
                        ['type' => 'text', 'text' => $this->instructions($type, $fields)],
                    ],
                ]],
                outputConfig: [
                    'effort' => 'low',
                    'format' => ['type' => 'json_schema', 'schema' => $this->schema(array_keys($fields))],
                ],
            );
        } catch (APIException $e) {
            // Status and error type only: never the key, the request or the document.
            Log::warning('Document reader: Claude API error', ['class' => $e::class, 'code' => $e->getCode()]);

            throw new DocumentReaderException(DocumentReaderException::UNAVAILABLE);
        } catch (Throwable $e) {
            Log::warning('Document reader: request failed', ['class' => $e::class]);

            throw new DocumentReaderException(DocumentReaderException::UNAVAILABLE);
        }

        if ($message->stopReason !== 'end_turn') {
            // refusal, max_tokens …: nothing reliable to show.
            throw new DocumentReaderException(DocumentReaderException::UNREADABLE);
        }

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                return $block->text;
            }
        }

        throw new DocumentReaderException(DocumentReaderException::UNREADABLE);
    }

    /**
     * @return array<string, mixed>
     */
    private function documentBlock(UploadedFile $file): array
    {
        $data = base64_encode((string) file_get_contents($file->getRealPath()));
        $mime = (string) $file->getMimeType();

        return $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => $data]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => $data]];
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function instructions(string $type, array $fields): string
    {
        $lines = array_map(
            fn (string $key, string $kind) => "- {$key}: ".(self::FIELDS[$key] ?? $key).($kind === 'date' ? ' (date)' : ''),
            array_keys($fields),
            $fields,
        );

        return 'This should be '.(self::DOCUMENTS[$type] ?? 'a vehicle export document').".\n"
            ."Find these fields:\n".implode("\n", $lines)."\n"
            .'Return only the fields you can read on the document.';
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function schema(array $keys): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'fields' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'key' => ['type' => 'string', 'enum' => $keys],
                            'value' => ['type' => 'string'],
                            'confidence' => ['type' => 'number'],
                        ],
                        'required' => ['key', 'value', 'confidence'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['fields'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Keep only known fields with usable values; drop dates that are not
     * real calendar dates.
     *
     * @param  array<string, string>  $fields
     * @return array<string, array{value: string, confidence: float}>
     */
    private function clean(mixed $answer, array $fields): array
    {
        $values = [];

        foreach (is_array($answer) ? ($answer['fields'] ?? []) : [] as $row) {
            $key = $row['key'] ?? null;
            $value = trim((string) ($row['value'] ?? ''));

            if (! is_string($key) || ! isset($fields[$key]) || $value === '' || isset($values[$key])) {
                continue;
            }

            if ($fields[$key] === 'date' && ! self::isDate($value)) {
                continue;
            }

            $values[$key] = [
                'value' => mb_substr($value, 0, 80),
                'confidence' => round(max(0.0, min(1.0, (float) ($row['confidence'] ?? 0))), 2),
            ];
        }

        return $values;
    }

    public static function isDate(string $value): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
