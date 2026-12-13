<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Directory;

use Fluko\Gpsr\Domain\DomainException;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Reports\CsvReport;

defined('ABSPATH') || exit;

/**
 * The directory as a CSV file: one contact per row, the column names are the
 * field keys, so the same file goes out, gets edited in a spreadsheet and
 * comes back.
 *
 * A row updates the contact with its ID, or the only contact of the role with
 * its name; otherwise it adds a new one. Nothing is deleted on import.
 */
final class DirectoryCsv
{
    public const COLUMNS = ['id', 'role', 'name', 'trade_name', 'address_1', 'address_2', 'postcode', 'city', 'state', 'country', 'email', 'contact_url', 'phone'];
    public const MAX_ROWS = 2000;

    public function __construct(private readonly PartyRepository $parties) {}

    /**
     * @param resource $out
     */
    public function write($out): void
    {
        fwrite($out, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a stream, not a file on disk.
        fputcsv($out, self::COLUMNS, ',', '"', '');

        foreach ($this->parties->all() as $party) {
            $data = $party->toArray();
            fputcsv($out, array_map(static fn(string $column): string => CsvReport::cell((string) $data[$column]), self::COLUMNS), ',', '"', '');
        }
    }

    /**
     * Reads a file and says what each row would do.
     *
     * @return list<array{line: int, action: 'new'|'update'|'same'|'error', id: int, data: array<string, string>, message: string}>
     */
    public function preview(string $file): array
    {
        $rows = self::read($file);
        $preview = [];

        foreach ($rows as $line => $row) {
            $preview[] = $this->check($line, $row);
        }

        return $preview;
    }

    /**
     * Applies the rows of a preview that add or change a contact.
     *
     * @param list<array{line: int, action: string, id: int, data: array<string, string>, message: string}> $preview
     *
     * @return array{created: int, updated: int}
     */
    public function apply(array $preview): array
    {
        $done = ['created' => 0, 'updated' => 0];

        foreach ($preview as $row) {
            if ($row['action'] !== 'new' && $row['action'] !== 'update') {
                continue;
            }

            try {
                $this->parties->save(Party::fromArray(['id' => $row['action'] === 'update' ? $row['id'] : 0] + $row['data']));
                $done[$row['action'] === 'new' ? 'created' : 'updated']++;
            } catch (DomainException | \RuntimeException) {
                continue;
            }
        }

        return $done;
    }

    /**
     * A stored preview read back in its typed form; anything else is dropped.
     *
     * @return list<array{line: int, action: string, id: int, data: array<string, string>, message: string}>
     */
    public static function rows(mixed $stored): array
    {
        $rows = [];

        foreach (is_array($stored) ? $stored : [] as $row) {
            if (! is_array($row) || ! is_array($row['data'] ?? null)) {
                continue;
            }

            $rows[] = [
                'line' => (int) ($row['line'] ?? 0),
                'action' => (string) ($row['action'] ?? ''),
                'id' => (int) ($row['id'] ?? 0),
                'data' => array_map(static fn(mixed $value): string => is_scalar($value) ? (string) $value : '', $row['data']),
                'message' => (string) ($row['message'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{line: int, action: 'new'|'update'|'same'|'error', id: int, data: array<string, string>, message: string}
     */
    private function check(int $line, array $row): array
    {
        $data = self::clean($row);
        $result = ['line' => $line, 'action' => 'error', 'id' => 0, 'data' => $data, 'message' => ''];
        $role = PartyRole::tryFrom($data['role']);

        if ($role === null) {
            $result['message'] = __('The role must be manufacturer, responsible_person or importer.', 'fluko-gpsr-for-woocommerce');

            return $result;
        }

        if ($data['name'] === '') {
            $result['message'] = __('The name is empty.', 'fluko-gpsr-for-woocommerce');

            return $result;
        }

        $current = null;
        $id = absint($row['id'] ?? 0);

        if ($id > 0) {
            $current = $this->parties->find($id);

            if ($current === null || $current->role !== $role) {
                $result['message'] = __('There is no contact with this ID and role. Clear the ID to add the row as a new contact.', 'fluko-gpsr-for-woocommerce');

                return $result;
            }
        } else {
            $found = $this->parties->byName($role, $data['name']);
            $current = count($found) === 1 ? $found[0] : null;
        }

        if ($current === null) {
            $result['action'] = 'new';

            return $result;
        }

        $result['id'] = $current->id;
        $now = $current->toArray();
        unset($now['id']);
        $result['action'] = array_map('strval', $now) == $data ? 'same' : 'update';

        return $result;
    }

    /**
     * @param array<string, string> $row
     *
     * @return array<string, string>
     */
    private static function clean(array $row): array
    {
        $data = [];

        foreach (self::COLUMNS as $column) {
            if ($column !== 'id') {
                $data[$column] = sanitize_text_field($row[$column] ?? '');
            }
        }

        $data['role'] = sanitize_key($data['role']);
        $data['country'] = strtoupper($data['country']);
        $email = trim($row['email'] ?? '');
        $data['email'] = is_email($email) !== false ? sanitize_email($email) : sanitize_text_field($email);
        $url = trim($row['contact_url'] ?? '');
        $data['contact_url'] = $url === '' ? '' : (preg_match('#^https?://#i', $url) === 1 ? esc_url_raw($url) : sanitize_text_field($url));

        // A cell the export protected from formulas comes back without the
        // leading apostrophe.
        foreach ($data as $key => $value) {
            if (preg_match("/^'[=+\\-@]/", $value) === 1) {
                $data[$key] = substr($value, 1);
            }
        }

        return $data;
    }

    /**
     * Rows keyed by line number, cells keyed by column name. Commas and
     * semicolons both work as separators, so a file saved by a spreadsheet
     * in any locale reads.
     *
     * @return array<int, array<string, string>>
     */
    private static function read(string $file): array
    {
        $handle = fopen($file, 'r'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads the uploaded temporary file.

        if ($handle === false) {
            return [];
        }

        $first = (string) fgets($handle);
        $first = (string) preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(static fn(?string $cell): string => sanitize_key(trim((string) $cell)), str_getcsv(trim($first), $separator, '"', ''));
        $rows = [];
        $line = 1;

        while (($cells = fgetcsv($handle, null, $separator, '"', '')) !== false && count($rows) < self::MAX_ROWS) {
            $line++;

            if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                continue;
            }

            $row = [];

            foreach ($header as $i => $column) {
                if (in_array($column, self::COLUMNS, true)) {
                    $row[$column] = trim((string) ($cells[$i] ?? ''));
                }
            }

            $rows[$line] = $row;
        }

        fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pairs with fopen above.

        return $rows;
    }
}
