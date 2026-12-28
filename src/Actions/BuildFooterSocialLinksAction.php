<?php

declare(strict_types=1);

namespace Capell\Socials\Actions;

use Capell\Core\Models\Site;
use Capell\Socials\Contracts\SocialNetworkRegistry;
use Capell\Socials\Data\PreparedSocialSiteData;
use Capell\Socials\Data\SocialProfileData;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The profiles an owner shows in Socials, in the shape of the links kept on the site itself, so a
 * theme's footer draws both the same way. A profile that came from such a link keeps its icon and
 * its words, and the footer looks as it did before Socials was added.
 *
 * @method static list<array<string, mixed>> run(Site $site, PreparedSocialSiteData $prepared)
 */
final class BuildFooterSocialLinksAction
{
    use AsFake;
    use AsObject;

    public function __construct(private readonly SocialNetworkRegistry $networkRegistry) {}

    /** @return list<array<string, mixed>> */
    public function handle(Site $site, PreparedSocialSiteData $prepared): array
    {
        $siteLinks = $site->getMeta('social_links', []);
        $siteLinks = is_array($siteLinks) ? array_filter($siteLinks, is_array(...)) : [];

        return array_map(function (SocialProfileData $profile) use ($siteLinks): array {
            $siteLink = array_find($siteLinks, fn (array $link): bool => $this->isSameProfile($link, $profile)) ?? [];

            return [
                'type' => $profile->label,
                // Without a title the footer shows the icon alone.
                'title' => filled($siteLink['title'] ?? null) ? $profile->label : null,
                'icon' => $siteLink['icon'] ?? config('capell-admin.social_types.' . $profile->networkKey . '.icon'),
                'file' => $siteLink['file'] ?? null,
                'url' => $this->address($siteLink, $profile),
            ];
        }, $prepared->profiles(null));
    }

    /** @param array<array-key, mixed> $link */
    private function isSameProfile(array $link, SocialProfileData $profile): bool
    {
        $type = $link['type'] ?? null;
        $network = is_string($type) && $type !== '' ? $this->networkRegistry->get($type) : null;

        return $network === null
            ? $profile->networkKey === 'custom' && ($link['url'] ?? null) === $profile->url
            : $network->key === $profile->networkKey;
    }

    /**
     * Socials keeps the short form of an address. One the owner has not changed stays as they wrote it.
     *
     * @param  array<array-key, mixed>  $siteLink
     */
    private function address(array $siteLink, SocialProfileData $profile): string
    {
        $written = $siteLink['url'] ?? null;
        $network = $this->networkRegistry->get($profile->networkKey);

        if (! is_string($written) || $network === null) {
            return $profile->url;
        }

        try {
            return $network->normalizer->normalize($written)->url === $profile->url ? $written : $profile->url;
        } catch (InvalidArgumentException) {
            return $profile->url;
        }
    }
}
