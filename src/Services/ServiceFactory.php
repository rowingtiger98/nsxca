<?php
declare(strict_types=1);

namespace NSXCA\Services;

use NSXCA\Services\Mock\MockEventService;
use NSXCA\Services\Mock\MockMemberService;
use NSXCA\Services\WildApricot\ApiClient;
use NSXCA\Services\WildApricot\RegionalEvents;
use NSXCA\Services\WildApricot\WaEventService;
use NSXCA\Services\WildApricot\WaMemberService;

/**
 * Picks the data source per area (config 'sources'), so login can go live
 * while events and levels are still sample data. Templates only see the
 * interfaces.
 */
final class ServiceFactory
{
    private ?EventService $events = null;
    private ?MemberService $members = null;
    private ?ContentRepository $content = null;
    private ?PhotoStore $photos = null;
    private ?ApiClient $wa = null;

    public function __construct(private array $config)
    {
    }

    /** True when $area ('members', 'events', 'levels') uses sample data. Null = any area. */
    public function isMock(?string $area = null): bool
    {
        $sources = $this->config['sources'] ?? [];
        if ($area === null) {
            return in_array('mock', $sources, true);
        }
        return ($sources[$area] ?? 'mock') !== 'wildapricot';
    }

    public function events(): EventService
    {
        return $this->events ??= $this->isMock('events')
            ? new MockEventService(ROOT . '/data/mock/events.json')
            : new WaEventService($this->wa(), $this->eventImagesByRegion(), (string) ($this->config['wildapricot']['portal_url'] ?? ''));
    }

    /** Member-submitted regional events (always Wild Apricot; needs the server api_key). */
    public function regionalEvents(): RegionalEvents
    {
        if (($this->config['wildapricot']['api_key'] ?? '') === '') {
            throw new \RuntimeException('Regional events need the Wild Apricot API key in config.local.php.');
        }
        return new RegionalEvents($this->wa(), array_keys($this->eventImagesByRegion()));
    }

    public function albumStore(): AlbumStore
    {
        $a = $this->config['albums'];
        return new AlbumStore($a['dir'], min((int) $a['max_upload_bytes'], ini_bytes('upload_max_filesize')), (int) $a['max_px']);
    }

    public function albums(): \NSXCA\Repositories\AlbumPhotos
    {
        return new \NSXCA\Repositories\AlbumPhotos(\NSXCA\Db::pdo());
    }

    public function membershipReport(): WildApricot\MembershipReport
    {
        if (($this->config['wildapricot']['api_key'] ?? '') === '') {
            throw new \RuntimeException('Reports need the Wild Apricot API key in config.local.php.');
        }
        return new WildApricot\MembershipReport($this->wa(), $this->config['cache_dir']);
    }

    /**
     * Region slug => default event image (under assets/img/). Regions from the
     * database are included too, so a region added there is recognised in WA tags.
     */
    private function eventImagesByRegion(): array
    {
        $out = [];
        foreach ($this->content()->get('regions') as $r) {
            $out[$r['slug']] = $r['image'];
        }
        try {
            foreach ((new \NSXCA\Repositories\Regions(\NSXCA\Db::pdo()))->all() as $r) {
                $out[$r['slug']] ??= 'hero/garage-lineup.jpg';
            }
        } catch (\Throwable) {
            // no database: the JSON list is enough
        }
        return $out;
    }

    public function members(): MemberService
    {
        if ($this->members) {
            return $this->members;
        }
        $mock = new MockMemberService(ROOT . '/data/mock');
        if ($this->isMock('members')) {
            return $this->members = $mock;
        }
        // Live login; membership levels from WA only if 'levels' is live too.
        return $this->members = new WaMemberService(
            $this->wa(),
            $this->config['wildapricot'],
            $this->isMock('levels') ? $mock : null,
            $this->content()->get('profile_fields')
        );
    }

    public function content(): ContentRepository
    {
        return $this->content ??= new ContentRepository(ROOT . '/data/content');
    }

    public function photos(): PhotoStore
    {
        $u = $this->config['uploads'];
        // Effective limit is the smaller of ours and PHP's own upload limit.
        $max = min((int) $u['max_bytes'], ini_bytes('upload_max_filesize'));
        return $this->photos ??= new PhotoStore($u['dir'], $max, (int) $u['max_per_member']);
    }

    public function boardPhotos(): BoardPhotos
    {
        return new BoardPhotos(ROOT . '/public/assets/img/board_members', min(8 * 1048576, ini_bytes('upload_max_filesize')));
    }

    public function mailer(): Mailer
    {
        return new Mailer((array) ($this->config['mail'] ?? []));
    }

    /** Region banners in public/assets/img/regions (wide, up to 2000px). */
    public function regionImages(): ImageStore
    {
        return new ImageStore(ROOT . '/public/assets/img/regions', min(12 * 1048576, ini_bytes('upload_max_filesize')), 'banner', 2000);
    }

        private function wa(): ApiClient
    {
        return $this->wa ??= new ApiClient($this->config['wildapricot'], $this->config['cache_dir']);
    }
}
