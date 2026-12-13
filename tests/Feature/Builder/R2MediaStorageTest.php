<?php

use Aws\MockHandler;
use Aws\Result;
use Illuminate\Support\Facades\Storage;

test('R2 uploads use the private bucket without unsupported ACL headers', function () {
    $handler = new MockHandler([new Result([])]);
    config(['filesystems.disks.r2-test' => [
        'driver' => 'r2',
        'key' => 'test-key',
        'secret' => 'test-secret',
        'region' => 'auto',
        'bucket' => 'private-media',
        'endpoint' => 'https://example.r2.cloudflarestorage.com',
        'use_path_style_endpoint' => true,
        'visibility' => 'private',
        'throw' => true,
        'handler' => $handler,
    ]]);

    Storage::disk('r2-test')->put('site-media/1/2/image', 'test image');

    $command = $handler->getLastCommand();
    expect($command->getName())->toBe('PutObject')
        ->and($command['Bucket'])->toBe('private-media')
        ->and($command['Key'])->toBe('site-media/1/2/image')
        ->and(isset($command['ACL']))->toBeFalse();
});
