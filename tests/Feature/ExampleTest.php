<?php

use App\Models\User;

test('returns a successful response', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
});

test('analytics is opt-in and excluded from sensitive entry points', function () {
    config(['services.atbound.site' => null]);
    $this->get(route('home'))->assertOk()->assertDontSee('atbound.com');
    config(['services.atbound.site' => 'example']);
    $this->get(route('home'))->assertSee('atbound.com/embed')->assertDontSee('atbound.com/api/p');
    $this->get(route('home', ['invite' => 'test']))->assertDontSee('atbound.com');
    $this->get(route('login'))->assertOk()->assertDontSee('atbound.com');
    $this->actingAs(User::factory()->create())->get(route('home'))->assertDontSee('atbound.com');
});
