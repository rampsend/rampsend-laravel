<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Tests;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Rampsend\Transport\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;

final class MailTransportTest extends TestCase
{
    public function testSendsThroughTheApi(): void
    {
        $this->fakeApi();
        $sent = Mail::html('<p>Hi Ada</p>', function (Message $m): void {
            $m->to('ada@example.com', 'Ada Lovelace')
                ->cc('bob@example.com')
                ->bcc('audit@acme.test')
                ->replyTo('support@acme.test', 'Acme, Support')
                ->subject('Welcome')
                ->attachData('hello', 'note.txt', ['mime' => 'text/plain']);
            $m->getSymfonyMessage()->getHeaders()->add(new MetadataHeader('order', '1042'));
            $m->getSymfonyMessage()->getHeaders()->add(new TagHeader('welcome'));
            $m->getSymfonyMessage()->getHeaders()->addTextHeader('X-Campaign', 'spring');
        });

        self::assertCount(1, TestCase::$requests);
        $r = TestCase::$requests[0];
        self::assertSame('POST', $r->method);
        self::assertStringEndsWith('/emails', $r->url);
        self::assertNotNull($r->header('idempotency-key'));
        $body = json_decode((string) $r->body, true);
        self::assertSame('Acme <hello@acme.test>', $body['from']);
        self::assertSame(['Ada Lovelace <ada@example.com>'], $body['to']);
        self::assertSame(['bob@example.com'], $body['cc']);
        self::assertSame(['audit@acme.test'], $body['bcc']);
        self::assertSame(['"Acme, Support" <support@acme.test>'], $body['reply_to']);
        self::assertSame('Welcome', $body['subject']);
        self::assertSame('<p>Hi Ada</p>', $body['html']);
        self::assertSame([['filename' => 'note.txt', 'content' => base64_encode('hello'), 'content_type' => 'text/plain']], $body['attachments']);
        self::assertSame(['order' => '1042', 'welcome' => 'true'], $body['tags']);
        self::assertSame(['X-Campaign' => 'spring'], $body['headers']);
        self::assertSame('em_test', $sent?->getMessageId());
    }

    public function testLongAndNonAsciiHeadersAreSentPlainAndUnfolded(): void
    {
        $this->fakeApi();
        $unsub = '<https://acme.test/unsubscribe/' . str_repeat('a', 120) . '>, <mailto:unsubscribe@acme.test?subject=' . str_repeat('b', 40) . '>';
        Mail::raw('x', function (Message $m) use ($unsub): void {
            $m->to('ada@example.com')->subject('x');
            $m->getSymfonyMessage()->getHeaders()->addTextHeader('List-Unsubscribe', $unsub);
            $m->getSymfonyMessage()->getHeaders()->addTextHeader('X-Note', 'Grüße aus Köln — ' . str_repeat('ž', 60));
        });
        $body = json_decode((string) TestCase::$requests[0]->body, true);
        self::assertSame($unsub, $body['headers']['List-Unsubscribe']);
        self::assertSame('Grüße aus Köln — ' . str_repeat('ž', 60), $body['headers']['X-Note']);
        foreach ($body['headers'] as $v) {
            self::assertDoesNotMatchRegularExpression('/[\r\n]|=\?utf-8\?/i', $v);
        }
    }

    public function testRefusesSenderHeader(): void
    {
        $this->fakeApi();
        $this->expectException(TransportException::class);
        Mail::raw('x', function (Message $m): void {
            $m->to('ada@example.com')->subject('x');
            $m->getSymfonyMessage()->getHeaders()->addMailboxHeader('Sender', 'other@evil.test');
        });
    }

    public function testApiErrorsBecomeTransportExceptionsWithoutTheKey(): void
    {
        $this->fakeApi();
        TestCase::$responses[] = new Response(422, ['x-request-id' => ['req_1']], '{"code":"invalid_from","detail":"The from domain is not verified."}');
        try {
            Mail::raw('x', fn (Message $m) => $m->to('ada@example.com')->subject('x'));
            self::fail('no exception');
        } catch (TransportException $e) {
            self::assertStringContainsString('invalid_from', $e->getMessage());
            self::assertStringNotContainsString(self::KEY, $e->getMessage());
        }
    }
}
