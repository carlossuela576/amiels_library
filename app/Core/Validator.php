<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side validation. Rules: required, nullable, string, int, numeric, money, email, min:n, max:n,
 * between:a,b, in:a,b, date, datetime, time, regex:/../, same:field, confirmed, isbn, alpha_dash,
 * unique:table,column[,ignoreId[,idColumn]], exists:table,column, password.
 */
final class Validator
{
    private array $errors = [];
    private array $clean = [];

    public function __construct(private array $data, private array $rules, private array $labels = [])
    {
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        $v = new self($data, $rules, $labels);
        $v->run();
        return $v;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function validated(): array
    {
        return $this->clean;
    }

    /** Throw ValidationException if invalid; return clean data otherwise. */
    public static function validate(array $data, array $rules, array $labels = []): array
    {
        $v = self::make($data, $rules, $labels);
        if ($v->fails()) {
            throw new ValidationException($v->errors(), $data);
        }
        return $v->validated();
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $this->data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $empty = $value === null || $value === '' || $value === [];
            $nullable = in_array('nullable', $rules, true);

            if ($empty) {
                if (in_array('required', $rules, true)) {
                    $this->errors[$field] = $this->label($field) . ' is required.';
                } else {
                    $this->clean[$field] = $nullable ? null : ($value ?? null);
                }
                continue;
            }

            foreach ($rules as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = $this->apply($name, $arg, $value, $field);
                if ($error !== null) {
                    $this->errors[$field] = $error;
                    break;
                }
            }
            if (!isset($this->errors[$field])) {
                if (in_array('int', $rules, true)) {
                    $value = (int) $value;
                }
                $this->clean[$field] = $value;
            }
        }
    }

    private function isNumericField(string $field): bool
    {
        $r = $this->rules[$field] ?? [];
        $r = is_array($r) ? $r : explode('|', $r);
        return (bool) array_intersect($r, ['int', 'numeric', 'money']);
    }

    private function apply(string $name, ?string $arg, mixed $value, string $field): ?string
    {
        $L = $this->label($field);
        $len = is_string($value) ? mb_strlen($value) : 0;
        switch ($name) {
            case 'required':
            case 'nullable':
                return null;
            case 'string':
                return is_string($value) ? null : "$L must be text.";
            case 'int':
                return filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$L must be a whole number.";
            case 'numeric':
                return is_numeric($value) ? null : "$L must be a number.";
            case 'money':
                return (is_string($value) || is_numeric($value)) && preg_match('/^\d{1,8}(\.\d{1,2})?$/', (string) $value)
                    ? null : "$L must be a valid amount (up to 2 decimals).";
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$L must be a valid email address.";
            case 'min':
                if ($this->isNumericField($field)) {
                    return (float) $value >= (float) $arg ? null : "$L must be at least $arg.";
                }
                return $len >= (int) $arg ? null : "$L must be at least $arg characters.";
            case 'max':
                if ($this->isNumericField($field)) {
                    return (float) $value <= (float) $arg ? null : "$L may not be greater than $arg.";
                }
                return $len <= (int) $arg ? null : "$L may not exceed $arg characters.";
            case 'between':
                [$a, $b] = explode(',', (string) $arg);
                return (float) $value >= (float) $a && (float) $value <= (float) $b ? null : "$L must be between $a and $b.";
            case 'in':
                return in_array((string) $value, explode(',', (string) $arg), true) ? null : "$L has an invalid value.";
            case 'date':
                $d = \DateTime::createFromFormat('Y-m-d', (string) $value);
                return $d && $d->format('Y-m-d') === $value ? null : "$L must be a valid date (YYYY-MM-DD).";
            case 'datetime':
                return strtotime((string) $value) !== false ? null : "$L must be a valid date and time.";
            case 'time':
                return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $value) ? null : "$L must be a valid time (HH:MM).";
            case 'regex':
                return preg_match((string) $arg, (string) $value) ? null : "$L format is invalid.";
            case 'alpha_dash':
                return preg_match('/^[A-Za-z0-9._-]+$/', (string) $value) ? null : "$L may only contain letters, numbers, dots, dashes and underscores.";
            case 'same':
                return ($this->data[$arg] ?? null) === $value ? null : "$L must match " . $this->label((string) $arg) . '.';
            case 'confirmed':
                return ($this->data[$field . '_confirmation'] ?? null) === $value ? null : "$L confirmation does not match.";
            case 'password':
                $min = (int) Settings::get('password_min_length', 8);
                if ($len < $min) {
                    return "$L must be at least $min characters.";
                }
                if (!preg_match('/[A-Za-z]/', $value) || !preg_match('/\d/', $value)) {
                    return "$L must contain at least one letter and one number.";
                }
                return null;
            case 'isbn':
                return self::isValidIsbn((string) $value) ? null : "$L is not a valid ISBN-10 or ISBN-13.";
            case 'unique':
                $p = explode(',', (string) $arg);
                $table = preg_replace('/\W/', '', $p[0]);
                $col = preg_replace('/\W/', '', $p[1] ?? $field);
                $sql = "SELECT COUNT(*) FROM `$table` WHERE `$col` = :v";
                $params = ['v' => $value];
                if (!empty($p[2])) {
                    $idCol = preg_replace('/\W/', '', $p[3] ?? 'id');
                    $sql .= " AND `$idCol` <> :ignore";
                    $params['ignore'] = (int) $p[2];
                }
                return (int) Database::get()->fetchColumn($sql, $params) === 0 ? null : "This $L is already in use.";
            case 'exists':
                $p = explode(',', (string) $arg);
                $table = preg_replace('/\W/', '', $p[0]);
                $col = preg_replace('/\W/', '', $p[1] ?? 'id');
                return (int) Database::get()->fetchColumn("SELECT COUNT(*) FROM `$table` WHERE `$col` = :v", ['v' => $value]) > 0
                    ? null : "Selected $L is invalid.";
        }
        return null;
    }

    public static function normalizeIsbn(string $isbn): string
    {
        return strtoupper(preg_replace('/[^0-9Xx]/', '', $isbn));
    }

    public static function isValidIsbn(string $isbn): bool
    {
        $s = self::normalizeIsbn($isbn);
        if (strlen($s) === 10) {
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $c = $s[$i];
                if ($c === 'X' && $i !== 9) {
                    return false;
                }
                $sum += ($c === 'X' ? 10 : (int) $c) * (10 - $i);
            }
            return $sum % 11 === 0;
        }
        if (strlen($s) === 13 && ctype_digit($s)) {
            $sum = 0;
            for ($i = 0; $i < 12; $i++) {
                $sum += (int) $s[$i] * ($i % 2 ? 3 : 1);
            }
            return (10 - $sum % 10) % 10 === (int) $s[12];
        }
        return false;
    }
}
