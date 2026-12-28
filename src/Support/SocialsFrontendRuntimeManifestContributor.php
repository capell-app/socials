<?php

declare(strict_types=1);

namespace Capell\Socials\Support;

use Capell\Core\Data\Rendering\FrontendRuntimeManifestData;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Frontend\Contracts\FrontendContextReader;
use Capell\Frontend\Contracts\FrontendRuntimeManifestContributor;
use Capell\Socials\Actions\BuildFooterSocialLinksAction;
use Capell\Socials\Actions\PrepareSocialSiteRenderDataAction;
use Capell\Socials\Providers\SocialsServiceProvider;

final class SocialsFrontendRuntimeManifestContributor implements FrontendRuntimeManifestContributor
{
    public const string RENDER_DATA_KEY = 'socials.site_render_data';

    /** A theme's footer draws these links in place of the ones kept on the site itself. */
    public const string FOOTER_LINKS_KEY = 'site.social_links';

    public function contribute(FrontendContextReader $context, FrontendRuntimeManifestData $manifest): void
    {
        $site = $context->site();
        $language = $context->language();

        if (! $site instanceof Site || ! $language instanceof Language) {
            return;
        }

        $prepared = PrepareSocialSiteRenderDataAction::run($site, $language->code);
        $context->setFrontendData(self::RENDER_DATA_KEY, $prepared);

        // The container knows this class as soon as Composer has the files. Until the owner adds
        // Socials, and once it is turned off, the site's own links stay in charge.
        if ($prepared->hasConfiguration && CapellCore::isPackageInstalled(SocialsServiceProvider::$packageName)) {
            $context->setFrontendData(self::FOOTER_LINKS_KEY, BuildFooterSocialLinksAction::run($site, $prepared));
        }
    }
}
