<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * Member profile editing: turns submitted form values into a validated list
 * of changes, given the editable field definitions from MemberService.
 *
 * Field definition shape (from MemberService::editableProfile):
 *   key     form-safe identifier, e.g. "f12345"
 *   label   WA field name ("Phone", "Address")
 *   code    WA system code or "" for custom fields
 *   type    text | textarea | number | date | checkbox | select | multi
 *   options [optionId => label] for select/multi
 *   value   current value, normalised: string, bool, or list of option ids
 *   help    optional description
 */
final class ProfileForm
{
    private const MAX_TEXT = 255;
    private const MAX_TEXTAREA = 2000;

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>} [changes keyed by field key, errors keyed by field key]
     */
    public static function changes(array $fields, array $post): array
    {
        $changes = [];
        $errors = [];
        $in = is_array($post['f'] ?? null) ? $post['f'] : [];

        foreach ($fields as $f) {
            $raw = $in[$f['key']] ?? null;
            [$value, $error] = self::clean($f, $raw);
            if ($error !== null) {
                $errors[$f['key']] = $error;
                continue;
            }
            if (!self::same($f['value'], $value)) {
                $changes[$f['key']] = $value;
            }
        }
        return [$changes, $errors];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function clean(array $f, mixed $raw): array
    {
        switch ($f['type']) {
            case 'checkbox':
                return [$raw !== null && $raw !== '' && $raw !== '0', null];

            case 'multi':
                $ids = array_values(array_unique(array_map('strval', is_array($raw) ? $raw : [])));
                foreach ($ids as $id) {
                    if (!isset($f['options'][$id])) {
                        return [null, 'Choose from the listed options.'];
                    }
                }
                sort($ids);
                return [$ids, null];

            case 'select':
                $id = is_string($raw) ? $raw : '';
                if ($id !== '' && !isset($f['options'][$id])) {
                    return [null, 'Choose from the listed options.'];
                }
                return [$id, null];

            case 'date':
                $d = is_string($raw) ? trim($raw) : '';
                if ($d === '') {
                    return ['', null];
                }
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
                return $dt && $dt->format('Y-m-d') === $d ? [$d, null] : [null, 'Enter a valid date.'];

            case 'number':
                $n = is_string($raw) ? trim($raw) : '';
                return ($n === '' || is_numeric($n)) ? [$n, null] : [null, 'Enter a number.'];

            default: // text, textarea
                $s = is_string($raw) ? $raw : '';
                // Drop control characters except newlines/tabs in long text.
                $s = trim((string) preg_replace($f['type'] === 'textarea' ? '/[^\P{C}\n\t]/u' : '/\p{C}/u', '', $s));
                $max = $f['type'] === 'textarea' ? self::MAX_TEXTAREA : self::MAX_TEXT;
                if (mb_strlen($s) > $max) {
                    return [null, "Keep this under {$max} characters."];
                }
                return [$s, null];
        }
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            $a = array_map('strval', (array) $a);
            $b = array_map('strval', (array) $b);
            sort($a);
            sort($b);
            return $a === $b;
        }
        if (is_bool($a) || is_bool($b)) {
            return (bool) $a === (bool) $b;
        }
        return (string) $a === (string) $b;
    }
}
