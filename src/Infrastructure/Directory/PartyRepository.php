<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Directory;

use Fluko\Gpsr\Domain\DomainException;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyDirectory;
use Fluko\Gpsr\Domain\PartyRole;

defined('ABSPATH') || exit;

/**
 * Reads and writes directory records, every field as a meta value of its
 * own. The post title mirrors the name for sorting and search only: title
 * filters encode characters such as "&", so the name is read from meta.
 */
final class PartyRepository implements PartyDirectory
{
    public const META_PREFIX = '_fluko_gpsr_';

    /** Marketplace sellers may pick the record for their products. */
    public const SHARED_META = '_fluko_gpsr_shared';

    private const FIELDS = [
        'role', 'name', 'trade_name', 'address_1', 'address_2', 'postcode', 'city', 'state', 'country',
        'email', 'contact_url', 'phone',
    ];

    /** @var array<int, Party|null> */
    private array $cache = [];

    public function find(int $id): ?Party
    {
        if ($id <= 0) {
            return null;
        }

        if (! array_key_exists($id, $this->cache)) {
            $this->cache[$id] = $this->load($id);
        }

        return $this->cache[$id];
    }

    /**
     * @return list<Party> Sorted by name.
     */
    public function all(?PartyRole $role = null): array
    {
        $args = [
            'post_type' => PartyPostType::POST_TYPE,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ];

        if ($role !== null) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query -- the directory holds tens of records, not thousands.
            $args['meta_query'] = [['key' => self::META_PREFIX . 'role', 'value' => $role->value]];
        }

        $parties = [];

        foreach (get_posts($args) as $id) {
            $party = $this->find((int) $id);

            if ($party !== null) {
                $parties[] = $party;
            }
        }

        return $parties;
    }

    /**
     * Contacts a marketplace seller may pick: its own and those the shop
     * shares with every seller.
     *
     * @return list<Party> Sorted by name.
     */
    public function forSeller(int $userId, ?PartyRole $role = null): array
    {
        return array_values(array_filter($this->all($role), fn(Party $party): bool => $this->usableBy($party->id, $userId)));
    }

    public function usableBy(int $partyId, int $userId): bool
    {
        return $this->find($partyId) !== null && ($this->ownerOf($partyId) === $userId || $this->isShared($partyId));
    }

    /**
     * The user who created the record. A seller edits only its own records.
     */
    public function ownerOf(int $partyId): int
    {
        return (int) get_post_field('post_author', $partyId);
    }

    public function isShared(int $partyId): bool
    {
        return get_post_meta($partyId, self::SHARED_META, true) === 'yes';
    }

    public function setShared(int $partyId, bool $shared): void
    {
        // WordPress keeps no meta for id 0 and ignores such calls anyway.
        if ($partyId < 1) {
            return;
        }

        $shared ? update_post_meta($partyId, self::SHARED_META, 'yes') : delete_post_meta($partyId, self::SHARED_META);
    }

    /**
     * Records of the role whose name or trade name matches, ignoring letter
     * case and repeated spaces. More than one result means the name is
     * ambiguous and the caller should ask for the ID.
     *
     * @return list<Party>
     */
    public function byName(PartyRole $role, string $name): array
    {
        $wanted = self::comparable($name);

        if ($wanted === '') {
            return [];
        }

        return array_values(array_filter(
            $this->all($role),
            static fn(Party $party): bool => self::comparable($party->name) === $wanted || self::comparable($party->tradeName) === $wanted,
        ));
    }

    public static function comparable(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    public function save(Party $party): int
    {
        $postarr = [
            'post_type' => PartyPostType::POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $party->name,
        ];

        if ($party->id > 0) {
            if ($this->find($party->id) === null) {
                throw new DomainException('The directory record does not exist.');
            }

            $postarr['ID'] = $party->id;
            $id = wp_update_post(wp_slash($postarr), true);
        } else {
            $id = wp_insert_post(wp_slash($postarr), true);
        }

        if ($id instanceof \WP_Error) {
            throw new \RuntimeException(esc_html($id->get_error_message()));
        }

        $data = $party->toArray();

        foreach (self::FIELDS as $field) {
            $value = (string) $data[$field];

            if ($value === '') {
                delete_post_meta($id, self::META_PREFIX . $field);
            } else {
                update_post_meta($id, self::META_PREFIX . $field, wp_slash($value));
            }
        }

        unset($this->cache[$id]);

        /**
         * Fires after a directory record was created or changed.
         *
         * @since 1.0.0
         *
         * @param int $id Record ID.
         */
        do_action('fluko_gpsr_party_saved', $id);

        return $id;
    }

    /**
     * Moves the record to the trash, so a mistake can be undone. Products
     * that point at it show the gap until it is restored or replaced.
     */
    public function trash(int $id): void
    {
        if ($this->find($id) !== null) {
            wp_trash_post($id);
        }

        unset($this->cache[$id]);
    }

    /**
     * @return list<Party> Records in the trash, newest first.
     */
    public function trashed(): array
    {
        $parties = [];

        foreach (get_posts([
            'post_type' => PartyPostType::POST_TYPE,
            'post_status' => 'trash',
            'posts_per_page' => 200,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ]) as $id) {
            $party = $this->load((int) $id, 'trash');

            if ($party !== null) {
                $parties[] = $party;
            }
        }

        return $parties;
    }

    public function restore(int $id): void
    {
        $post = get_post($id);

        if ($post instanceof \WP_Post && $post->post_type === PartyPostType::POST_TYPE && $post->post_status === 'trash') {
            wp_untrash_post($id);
            // Core restores to draft since 5.6; a record is either live or trashed.
            wp_update_post(['ID' => $id, 'post_status' => 'publish']);
        }

        unset($this->cache[$id]);
    }

    public function forget(int $id): void
    {
        unset($this->cache[$id]);
    }

    private function load(int $id, string $status = 'publish'): ?Party
    {
        $post = get_post($id);

        if (! $post instanceof \WP_Post || $post->post_type !== PartyPostType::POST_TYPE || $post->post_status !== $status) {
            return null;
        }

        $data = ['id' => $id];

        foreach (self::FIELDS as $field) {
            $data[$field] = (string) get_post_meta($id, self::META_PREFIX . $field, true);
        }

        try {
            return Party::fromArray($data);
        } catch (DomainException) {
            return null;
        }
    }
}
