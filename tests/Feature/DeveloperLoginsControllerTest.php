<?php

namespace DutchCodingCompany\FilamentDeveloperLogins\Tests\Feature;

use DutchCodingCompany\FilamentDeveloperLogins\FilamentDeveloperLoginsPlugin;
use DutchCodingCompany\FilamentDeveloperLogins\Tests\Fixtures\TestUser;
use DutchCodingCompany\FilamentDeveloperLogins\Tests\TestCase;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

final class DeveloperLoginsControllerTest extends TestCase
{
    public function test_user_can_login_with_defined_users(): void
    {
        $user = TestUser::factory()->create([
            'email' => 'developer@dutchcodingcompany.com',
        ]);

        $this->post(route('filament-developer-logins.login-as'), [
            'credentials' => $user->email,
            'panel_id' => 'test-panel',
        ])->assertRedirect();

        $this->assertAuthenticated();
        $this->assertEquals($user->toArray(), Filament::auth()->user()->toArray());
    }

    public function test_if_user_is_not_allowed_to_login_on_the_panel_the_user_is_logged_out(): void
    {
        $user = TestUser::factory()->create([
            'email' => 'developer@dutchcodingcompany.com',
            'is_admin' => false,
        ]);

        $this->post(route('filament-developer-logins.login-as'), [
            'credentials' => $user->email,
            'panel_id' => 'test-panel',
        ])->assertRedirect();

        $this->assertFalse(Filament::auth()->check());
    }

    public function test_an_exception_is_thrown_when_the_email_is_not_registered(): void
    {
        $user = TestUser::factory()->create();

        $this->post(route('filament-developer-logins.login-as'), [
            'credentials' => $user->email,
            'panel_id' => 'test-panel',
        ])->assertStatus(500);
    }

    public function test_403_is_returned_when_plugin_is_disabled(): void
    {
        FilamentDeveloperLoginsPlugin::current()
            ->enabled();

        $user = TestUser::factory()->create([
            'email' => 'developer@dutchcodingcompany.com',
        ]);

        $this->post(route('filament-developer-logins.login-as'), [
            'credentials' => $user->email,
            'panel_id' => 'test-panel',
        ])->assertForbidden();
    }

    public function test_modify_query_using_can_remove_a_global_scope_that_hides_the_user(): void
    {
        $user = TestUser::factory()->create([
            'email' => 'developer@dutchcodingcompany.com',
        ]);

        TestUser::addGlobalScope('hide_developer', function (Builder $query): void {
            $query->where('email', '!=', 'developer@dutchcodingcompany.com');
        });

        try {
            FilamentDeveloperLoginsPlugin::current()
                ->modifyQueryUsing(
                    fn (Builder $query): Builder => $query->withoutGlobalScope('hide_developer')
                );

            $this->post(route('filament-developer-logins.login-as'), [
                'credentials' => $user->email,
                'panel_id' => 'test-panel',
            ])->assertRedirect();

            $this->assertAuthenticated();
            $this->assertEquals($user->toArray(), Filament::auth()->user()->toArray());
        } finally {
            TestUser::clearBootedModels();
        }
    }

    public function test_modify_query_using_callback_can_modify_the_query_in_place(): void
    {
        $user = TestUser::factory()->create([
            'email' => 'developer@dutchcodingcompany.com',
        ]);

        FilamentDeveloperLoginsPlugin::current()
            ->modifyQueryUsing(function (Builder $query): void {
                $query->where('is_admin', false);
            });

        $this->post(route('filament-developer-logins.login-as'), [
            'credentials' => $user->email,
            'panel_id' => 'test-panel',
        ])->assertRedirect()
            ->assertSessionHasErrors('developer-logins-failed');

        $this->assertFalse(Filament::auth()->check());
    }

    public function test_modify_query_using_defaults_to_null_and_can_be_cleared(): void
    {
        $plugin = FilamentDeveloperLoginsPlugin::current();

        $this->assertNull($plugin->getModifyQueryUsing());

        $callback = fn (Builder $query): Builder => $query;

        $this->assertSame($plugin, $plugin->modifyQueryUsing($callback));
        $this->assertSame($callback, $plugin->getModifyQueryUsing());

        $plugin->modifyQueryUsing(null);

        $this->assertNull($plugin->getModifyQueryUsing());
    }
}
