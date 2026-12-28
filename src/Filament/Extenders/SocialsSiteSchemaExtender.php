<?php

declare(strict_types=1);

namespace Capell\Socials\Filament\Extenders;

use Capell\Admin\Support\Schemas\AbstractSiteSchemaExtender;
use Capell\Socials\Filament\Pages\SocialsPage;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Override;

/** The site form leaves its own social links out while Socials keeps them, so it says where they are. */
final class SocialsSiteSchemaExtender extends AbstractSiteSchemaExtender
{
    #[Override]
    public function extendSiteMetaDetailsComponents(Schema $schema, array $components): array
    {
        return [
            ...$components,
            TextEntry::make('social_links_moved')
                ->label(__('capell-socials::socials.admin.profiles'))
                ->state(__('capell-socials::socials.site_form.moved'))
                ->url(static fn (): ?string => SocialsPage::canAccess() ? SocialsPage::getUrl() : null)
                ->columnSpanFull(),
        ];
    }
}
