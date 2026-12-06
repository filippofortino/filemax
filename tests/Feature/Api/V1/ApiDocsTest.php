<?php

declare(strict_types=1);

it('publishes the API reference to anyone', function (): void {
    $this->get(route('scramble.docs.ui'))
        ->assertOk()
        ->assertSee('cdn.jsdelivr.net/npm/@scalar/api-reference@', false)
        // "Try it" must never route tokens through Scalar's proxy.
        ->assertDontSee('proxy.scalar.com', false);

    $this->getJson(route('scramble.docs.document'))
        ->assertOk()
        ->assertJsonPath('info.title', 'Filemax API')
        ->assertJsonPath('tags.*.name', ['Account', 'Transfers', 'Uploads', 'Received', 'Drops'])
        ->assertJsonStructure([
            'paths' => ['/user', '/transfers', '/transfers/{transfer}/files/{file}/parts', '/transfers/{transfer}/finalize', '/received', '/received/{transfer}/block', '/drops', '/drop-link', '/drop-link/handle', '/drop-link/pause'],
            'components' => ['schemas' => ['Transfer', 'TransferFile', 'ReceivedUpload', 'Drop', 'DropLink']],
        ])
        ->assertJsonMissingPath('components.schemas.StoreTransferRequest')
        ->assertJsonMissingPath('paths./transfers/{transfer}/files/{file}/content');
});
