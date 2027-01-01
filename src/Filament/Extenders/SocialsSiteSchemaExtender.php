<?php

declare(strict_types=1);

namespace Capell\Socials\Filament\Extenders;

use Capell\Admin\Support\Schemas\AbstractSiteSchemaExtender;
use Capell\Core\Models\Site;
use Capell\Socials\Filament\Pages\SocialsPage;
use Capell\Socials\Models\SocialProfile;
use Capell\Socials\Support\SocialNetworkRegistry;
use Capell\Socials\Support\SocialSiteId;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Override;

/** The site form leaves its own social links out while Socials keeps them, so it shows them and leads to where they are changed. */
final class SocialsSiteSchemaExtender extends AbstractSiteSchemaExtender
{
    #[Override]
    public function extendSiteMetaDetailsComponents(Schema $schema, array $components): array
    {
        return [
            ...$components,
            TextEntry::make('shown_social_links')
                ->label(__('capell-socials::socials.admin.profiles'))
                ->state(static fn (?Model $record): array => $record instanceof Site ? self::shownNetworks($record) : [])
                ->badge()
                ->color('gray')
                ->placeholder(__('capell-socials::socials.site_form.none'))
                ->belowContent(Action::make('editSocialLinks')
                    ->label(__('capell-socials::socials.site_form.edit'))
                    ->icon(Heroicon::OutlinedShare)
                    ->link()
                    ->url(static fn (?Model $record): ?string => $record instanceof Site ? SocialsPage::getUrl(['site' => SocialSiteId::from($record)]) : null))
                ->visible(static fn (?Model $record): bool => $record instanceof Site && $record->exists && ! $record->trashed() && SocialsPage::canAccess())
                ->columnSpanFull(),
        ];
    }

    /** @return list<string> the names of the links that visitors see, in their order */
    private static function shownNetworks(Site $site): array
    {
        $networks = resolve(SocialNetworkRegistry::class);

        return array_values(SocialProfile::query()
            ->where('site_id', $site->getKey())
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['network_key', 'custom_label'])
            ->map(static fn (SocialProfile $profile): string => (string) ($profile->network_key === null
                ? ($profile->custom_label ?: __('capell-socials::socials.admin.custom_link'))
                : ($networks->get($profile->network_key)?->resolveLabel() ?? $profile->network_key)))
            ->all());
    }
}
