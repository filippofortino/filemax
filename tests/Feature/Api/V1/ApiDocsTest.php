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
        ->assertJsonPath('tags.*.name', ['Account', 'Transfers', 'Uploads', 'Received', 'Drops', 'Secrets'])
        ->assertJsonStructure([
            'paths' => ['/user', '/transfers', '/transfers/{transfer}/files/{file}/parts', '/transfers/{transfer}/finalize', '/received', '/received/{transfer}/block', '/drops', '/drop-link', '/drop-link/handle', '/drop-link/pause', '/secrets', '/secrets/{secret}', '/user/token', '/cli/token'],
            'components' => ['schemas' => ['Transfer', 'TransferFile', 'ReceivedUpload', 'Drop', 'DropLink', 'Secret']],
        ])
        ->assertJsonMissingPath('components.schemas.StoreTransferRequest')
        ->assertJsonMissingPath('paths./transfers/{transfer}/files/{file}/content');
});

it('types the reference precisely enough for generated clients', function (): void {
    $document = $this->getJson(route('scramble.docs.document'))->assertOk();
    $user = 'paths./user.get.responses.200.content.application/json.schema.properties.data.properties';
    $drop = 'paths./drops.post.requestBody.content.application/json.schema.properties';

    $document
        ->assertJsonPath("{$user}.organization.properties.personal.type", 'boolean')
        ->assertJsonPath("{$user}.abilities.items.type", 'string')
        // Day counts are integers, so their enums must be too.
        ->assertJsonPath("{$drop}.accept_days.enum", [1, 7, 14, 30])
        ->assertJsonPath("{$drop}.keep_days.enum", [7, 14, 30])
        ->assertJsonPath('paths./drop-link.put.requestBody.content.application/json.schema.properties.keep_days.enum', [7, 14, 30])
        ->assertJsonPath('paths./secrets.post.requestBody.content.application/json.schema.properties.max_views.enum', [1, 5])
        ->assertJsonPath('paths./secrets.post.responses.201.content.application/json.schema.properties.data.$ref', '#/components/schemas/Secret')
        ->assertJsonPath('paths./cli/token.post.security', [])
        ->assertJsonPath('paths./cli/token.post.responses.200.content.application/json.schema.properties.data.properties.tokens.items.properties.token.type', 'string');

    foreach (['get', 'put', 'delete'] as $method) {
        $document->assertJsonPath("paths./drop-link.{$method}.responses.404.\$ref", '#/components/responses/NotFoundHttpException');
    }
    foreach (['post', 'delete'] as $method) {
        $document->assertJsonPath("paths./drop-link/pause.{$method}.responses.404.\$ref", '#/components/responses/NotFoundHttpException');
    }
});
