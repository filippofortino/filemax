<?php

declare(strict_types=1);

it('publishes the API reference to anyone', function (): void {
    $this->get(route('scramble.docs.ui'))->assertOk();

    $this->getJson(route('scramble.docs.document'))
        ->assertOk()
        ->assertJsonPath('info.title', 'Filemax API')
        ->assertJsonStructure(['paths' => ['/user', '/transfers', '/transfers/{transfer}/files/{file}/parts', '/transfers/{transfer}/finalize', '/received', '/drops']])
        ->assertJsonMissingPath('paths./transfers/{transfer}/files/{file}/content');
});
