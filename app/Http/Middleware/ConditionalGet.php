<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ConditionalGet
{
    /**
     * Set an ETag on successful GET/HEAD responses and answer a matching
     * If-None-Match with 304 Not Modified.
     *
     * Can be switched off globally with ETAG_ENABLED=false.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!config('etag.enabled')
            || !$request->isMethodCacheable()
            || !$response->isSuccessful()
            || !$response->getContent()
        ) {
            return $response;
        }

        // md5 keeps ETags identical to those issued by werk365/etagconditionals,
        // so existing client caches stay valid. xxh128 (PHP >= 8.1) is a faster
        // non-cryptographic alternative if this is ever revisited; switching
        // costs each client one cache miss.
        $response->setEtag(md5($response->getContent()));

        // Weak comparison per RFC 7232; sets 304 on a match.
        $response->isNotModified($request);

        return $response;
    }
}
