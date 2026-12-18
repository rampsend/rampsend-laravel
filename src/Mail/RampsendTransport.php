<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Mail;

use Rampsend\Client;
use Rampsend\Exception\RampsendException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Header\HeaderInterface;
use Symfony\Component\Mime\Header\ParameterizedHeader;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Part\DataPart;

/**
 * The `rampsend` mail transport: sends Laravel mail through the Rampsend API.
 *
 * Tags: `$message->getHeaders()->add(new MetadataHeader('order', '1042'))` becomes the tag
 * order=1042, and a TagHeader('welcome') becomes welcome=true.
 */
final class RampsendTransport extends AbstractTransport
{
    /** Headers the API builds itself; they are never passed on as custom headers. */
    private const BUILT_IN_HEADERS = [
        'from', 'to', 'cc', 'bcc', 'reply-to', 'subject', 'content-type', 'content-transfer-encoding',
        'mime-version', 'date', 'message-id', 'x-mailer',
    ];

    /** Headers that would change who the email claims to be from or where bounces go. */
    private const REFUSED_HEADERS = ['sender', 'return-path'];

    public function __construct(private readonly Client $client)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'rampsend';
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $payload = $this->payload($email);

        try {
            $result = $this->client->emails->send($payload);
        } catch (RampsendException $e) {
            throw new TransportException('Rampsend did not accept the email: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }

        $id = $result['id'] ?? ($result['data'][0]['id'] ?? null);
        if (is_string($id) && $id !== '') {
            $message->setMessageId($id);
        }
    }

    /** @return array<string, mixed> */
    private function payload(Email $email): array
    {
        $from = $email->getFrom();
        if (count($from) !== 1) {
            throw new TransportException('Rampsend needs exactly one From address.');
        }

        $payload = [
            'from' => self::address($from[0]),
            'to' => self::addresses($email->getTo()),
            'subject' => (string) $email->getSubject(),
        ];
        if ($email->getTo() === []) {
            throw new TransportException('Rampsend needs at least one To address.');
        }
        foreach (['cc' => $email->getCc(), 'bcc' => $email->getBcc(), 'reply_to' => $email->getReplyTo()] as $field => $list) {
            if ($list !== []) {
                $payload[$field] = self::addresses($list);
            }
        }

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        if ($html !== null) {
            $payload['html'] = is_resource($html) ? (string) stream_get_contents($html) : (string) $html;
        }
        if ($text !== null) {
            $payload['text'] = is_resource($text) ? (string) stream_get_contents($text) : (string) $text;
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $attachments[] = self::attachment($part);
        }
        if ($attachments !== []) {
            $payload['attachments'] = $attachments;
        }

        $headers = [];
        $tags = [];
        foreach ($email->getHeaders()->all() as $header) {
            $name = strtolower($header->getName());
            if ($header instanceof MetadataHeader) {
                $tags[$header->getKey()] = $header->getValue();
                continue;
            }
            if ($header instanceof TagHeader) {
                $tags[$header->getValue()] = 'true';
                continue;
            }
            if (in_array($name, self::REFUSED_HEADERS, true)) {
                throw new TransportException(sprintf('Rampsend does not accept a custom "%s" header.', $header->getName()));
            }
            if (in_array($name, self::BUILT_IN_HEADERS, true)) {
                continue;
            }
            $headers[$header->getName()] = self::headerValue($header);
        }
        if ($headers !== []) {
            $payload['headers'] = $headers;
        }
        if ($tags !== []) {
            $payload['tags'] = $tags;
        }

        return $payload;
    }

    /** @return array<string, string> */
    private static function attachment(DataPart $part): array
    {
        $out = [
            'filename' => (string) ($part->getFilename() ?? 'attachment'),
            'content' => base64_encode($part->getBody()),
            'content_type' => $part->getMediaType() . '/' . $part->getMediaSubtype(),
        ];
        if ($part->getDisposition() === 'inline' && $part->hasContentId()) {
            $out['content_id'] = $part->getContentId();
        }

        return $out;
    }

    /**
     * @param list<Address> $list
     *
     * @return list<string>
     */
    private static function addresses(array $list): array
    {
        return array_map(self::address(...), $list);
    }

    private static function address(Address $a): string
    {
        $name = trim(str_replace(["\r", "\n"], ' ', $a->getName()));
        if ($name === '') {
            return $a->getAddress();
        }
        if (preg_match('/^[A-Za-z0-9 !#$%&\'*+\/=?^_`{|}~.-]+$/', $name) !== 1) {
            $name = '"' . addcslashes($name, '"\\') . '"';
        }

        return $name . ' <' . $a->getAddress() . '>';
    }

    /**
     * The header's plain value: not RFC 2047-encoded and not folded (the API encodes and folds
     * headers itself and refuses line breaks). CR, LF and NUL are refused here.
     */
    private static function headerValue(HeaderInterface $header): string
    {
        if ($header instanceof UnstructuredHeader && !$header instanceof ParameterizedHeader) {
            $value = $header->getValue();
        } else {
            // Structured headers (addresses, ids, parameters): unfold Symfony's line folding.
            $value = preg_replace('/\r\n[ \t]+/', ' ', $header->getBodyAsString()) ?? '';
        }
        if (preg_match('/[\r\n\x00]/', $value) === 1) {
            throw new TransportException(sprintf('The "%s" header contains a line break.', $header->getName()));
        }

        return $value;
    }
}
