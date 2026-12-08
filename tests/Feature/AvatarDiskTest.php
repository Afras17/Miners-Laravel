<?php

// AC-5
it('keeps the private disk outside public/', function () {
    $root = config('filesystems.disks.local.root');

    expect($root)->toBe(storage_path('app/private'))
        ->and(str_starts_with($root, public_path()))->toBeFalse();
});
