<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\ConditionalGet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ConditionalGetTest extends TestCase
{
    private const BODY = '[{"code":"TST0001"}]';

    protected function setUp(): void
    {
        parent::setUp();
        // Be explicit, rather than relying on the default.
        config(['etag.enabled' => true]);
    }

    /**
     * Run the middleware against a canned response.
     */
    private function handle(Request $request, $response = null)
    {
        $response = $response ?? new Response(self::BODY, 200);

        return (new ConditionalGet())->handle($request, function () use ($response) {
            return $response;
        });
    }

    private function request(string $method = 'GET', ?string $ifNoneMatch = null): Request
    {
        $server = $ifNoneMatch === null ? [] : ['HTTP_IF_NONE_MATCH' => $ifNoneMatch];

        return Request::create('/test', $method, [], [], [], $server);
    }

    private function etag(): string
    {
        return '"' . md5(self::BODY) . '"';
    }

    public function testGetWithContentGetsQuotedMd5Etag(): void
    {
        $response = $this->handle($this->request());

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($this->etag(), $response->headers->get('ETag'));
        $this->assertEquals(self::BODY, $response->getContent());
    }

    public function testHeadGetsEtag(): void
    {
        $response = $this->handle($this->request('HEAD'));

        $this->assertEquals($this->etag(), $response->headers->get('ETag'));
    }

    #[DataProvider('matchingTagProvider')]
    public function testMatchingIfNoneMatchGives304(string $tag): void
    {
        $response = $this->handle($this->request('GET', $tag));

        $this->assertEquals(304, $response->getStatusCode());
        $this->assertEquals($this->etag(), $response->headers->get('ETag'));
    }

    public static function matchingTagProvider(): array
    {
        $etag = '"' . md5(self::BODY) . '"';

        return [
            'strong' => [$etag],
            'weak' => ['W/' . $etag],
            'wildcard' => ['*'],
            'in a list' => ['"other", ' . $etag],
        ];
    }

    public function testNonMatchingIfNoneMatchGives200(): void
    {
        $response = $this->handle($this->request('GET', '"not-a-match"'));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($this->etag(), $response->headers->get('ETag'));
        $this->assertEquals(self::BODY, $response->getContent());
    }

    #[DataProvider('unsafeMethodProvider')]
    public function testUnsafeMethodsAreIgnoredEvenWithMatchingTag(string $method): void
    {
        $response = $this->handle($this->request($method, $this->etag()));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertFalse($response->headers->has('ETag'));
    }

    public static function unsafeMethodProvider(): array
    {
        return [['POST'], ['PUT'], ['PATCH'], ['DELETE']];
    }

    #[DataProvider('unsuccessfulStatusProvider')]
    public function testUnsuccessfulResponsesAreIgnored(int $status): void
    {
        $response = $this->handle(
            $this->request('GET', $this->etag()),
            new Response(self::BODY, $status)
        );

        $this->assertEquals($status, $response->getStatusCode());
        $this->assertFalse($response->headers->has('ETag'));
    }

    public static function unsuccessfulStatusProvider(): array
    {
        return [[301], [403], [404], [500]];
    }

    public function testEmptyBodyIsIgnored(): void
    {
        $response = $this->handle($this->request(), new Response('', 200));

        $this->assertFalse($response->headers->has('ETag'));
    }

    public function testStreamedResponseIsIgnored(): void
    {
        $streamed = new StreamedResponse(function () {
            echo self::BODY;
        });

        $response = $this->handle($this->request(), $streamed);

        $this->assertSame($streamed, $response);
        $this->assertFalse($response->headers->has('ETag'));
    }

    public function testDisabledFlagSkipsEverything(): void
    {
        config(['etag.enabled' => false]);

        $response = $this->handle($this->request('GET', $this->etag()));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertFalse($response->headers->has('ETag'));
        $this->assertEquals(self::BODY, $response->getContent());
    }
}
