<?php

declare(strict_types=1);

use Capell\Admin\Filament\Resources\Sites\Pages\EditSite;
use Capell\Core\Models\Site;
use Capell\Socials\Filament\Pages\SocialsPage;
use Capell\Socials\Models\SocialProfile;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(CreatesAdminUser::class);

it('shows the links that visitors see and leads to the screen of this site', function (): void {
    $this->actingAsAdmin();
    Site::factory()->create(['name' => 'Another site']);
    $site = Site::factory()->create(['name' => 'Pottery']);

    Livewire::test(EditSite::class, ['record' => $site->getRouteKey()])
        ->assertSee(__('capell-socials::socials.site_form.none'));

    foreach ([['youtube', null, true, 2], ['facebook', null, true, 1], ['instagram', null, false, 3], [null, 'Our shop', true, 4]] as [$network, $label, $isShown, $order]) {
        SocialProfile::query()->create([
            'site_id' => $site->id, 'network_key' => $network, 'custom_label' => $label,
            'profile_value' => 'https://example.com/pottery', 'sort_order' => $order, 'is_enabled' => $isShown,
        ]);
    }

    Livewire::test(EditSite::class, ['record' => $site->getRouteKey()])
        ->assertSeeInOrder(['Facebook', 'YouTube', 'Our shop'])
        ->assertDontSee('Instagram')
        ->assertDontSee(__('capell-socials::socials.site_form.none'))
        ->assertSeeHtml(SocialsPage::getUrl(['site' => $site->id]));

    Livewire::withQueryParams(['site' => (string) $site->id])->test(SocialsPage::class)->assertSet('activeSiteName', 'Pottery');
});

it('says that no links are shown when all of them are off, and leads nowhere from a deleted site', function (): void {
    // Bug caught: Socials cannot open a deleted site, so the link showed another site's links to change.
    $this->actingAsAdmin();
    $site = Site::factory()->create(['name' => 'Pottery']);
    SocialProfile::query()->create(['site_id' => $site->id, 'network_key' => 'youtube', 'profile_value' => 'https://example.com/pottery', 'sort_order' => 1, 'is_enabled' => false]);

    Livewire::test(EditSite::class, ['record' => $site->getRouteKey()])
        ->assertSee(__('capell-socials::socials.site_form.none'))
        ->assertSeeHtml(SocialsPage::getUrl(['site' => $site->id]));

    Site::query()->whereKey($site->id)->update(['deleted_at' => now()]);

    Livewire::test(EditSite::class, ['record' => $site->getRouteKey()])
        ->assertSuccessful()
        ->assertDontSeeHtml(SocialsPage::getUrl(['site' => $site->id]));
});

it('leaves the links out of the site form for somebody who may not open Socials', function (): void {
    $site = Site::factory()->create();
    $permissions = ['ViewAny:Site', 'View:Site', 'Update:Site'];
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    // Somebody who looks after every site but was not given Socials.
    $editor = new class extends User
    {
        protected $table = 'users';

        public function isGlobalAdmin(): bool
        {
            return true;
        }

        public function guardName(): string
        {
            return 'web';
        }

        public function getMorphClass(): string
        {
            return (new User)->getMorphClass();
        }
    };
    $editor->forceFill(User::factory()->create()->getAttributes());
    $editor->exists = true;
    $editor->givePermissionTo($permissions);
    $this->actingAs($editor);

    Livewire::test(EditSite::class, ['record' => $site->getRouteKey()])
        ->assertSuccessful()
        ->assertDontSee(__('capell-socials::socials.site_form.edit'));
});
