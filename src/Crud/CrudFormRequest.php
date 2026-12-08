<?php

namespace HoangPhamDev\LaravelQuickAdmin\Crud;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

abstract class CrudFormRequest extends FormRequest
{
    public const CONTROLLER = GeneratedCrud::class;
    public const UPDATING = false;
    private ?Model $record = null;

    public function authorize(): bool
    {
        $controller = $this->controller();
        if (static::UPDATING) {
            $this->record = $controller->authorizedRecord($this, (string) $this->route('record'), 'update');
        } else {
            $controller->authorize($this, 'create', $controller::MODEL);
            $controller->scope($controller->admin($this));
        }

        return true;
    }

    public function rules(): array
    {
        $controller = $this->controller();
        $model = new ($controller::MODEL)();
        $rules = [];
        foreach ($controller::FIELDS as $name => $field) {
            if (!$field['editable']) {
                continue;
            }

            $definition = $field['validation'];
            $fieldRules = ['bail', !static::UPDATING && $definition['requiredOnCreate'] ? 'required' : 'sometimes'];
            if ($definition['nullable']) {
                $fieldRules[] = 'nullable';
            } elseif ($fieldRules[1] === 'sometimes') {
                $fieldRules[] = 'required';
            }
            if (isset($definition['upload'])) {
                $upload = $definition['upload'];
                $mimeTypes = 'image/jpeg,image/png,image/webp'.($upload['kind'] === 'file' ? ',application/pdf' : '');
                $rules[$name] = [...$fieldRules, 'file', 'max:'.$upload['maxKiB'], 'mimetypes:'.$mimeTypes];

                continue;
            }
            array_push($fieldRules, ...$this->typeRules($definition));

            if ($definition['multiSelect'] ?? false) {
                $fieldRules[] = static function (string $attribute, mixed $value, \Closure $fail) use ($definition): void {
                    $items = json_decode($value, false, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($items) || count($items) > count($definition['choices'])
                        || array_filter($items, static fn ($item) => !in_array($item, $definition['choices'], true))
                        || count(array_unique($items)) !== count($items)) {
                        $fail(__('Select distinct values from the available choices.'));
                    }
                };
            }

            if ($definition['unique']) {
                $unique = Rule::unique($model::class, $name);
                if ($this->record !== null) {
                    $unique->ignore($this->record);
                }
                $fieldRules[] = $unique;
            }
            if ($field['relation'] !== null) {
                $fieldRules[] = function (string $attribute, mixed $value, \Closure $fail) use ($model, $field): void {
                    if (!$this->related($model, $attribute, $value, $field['relation'], lock: false)) {
                        $fail(__('The selected relation is unavailable.'));
                    }
                };
            }

            $rules[$name] = $fieldRules;
        }

        return $rules;
    }

    public function values(Model $model): array
    {
        $controller = $this->controller();
        $values = $this->validated();
        foreach ($values as $name => &$value) {
            if ($value === null) {
                continue;
            }

            $field = $controller::FIELDS[$name];
            if ($field['relation'] !== null && !$this->related($model, $name, $value, $field['relation'], lock: true)) {
                throw ValidationException::withMessages([$name => __('The selected relation is unavailable.')]);
            }
            $value = match ($field['transport']) {
                'boolean' => in_array($value, [true, 1, '1'], true),
                'json' => $model->hasCast($name) ? json_decode($value, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING) : $value,
                'datetime' => (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
                default => $value,
            };
        }
        unset($value);

        return $values;
    }

    private function typeRules(array $definition): array
    {
        return match ($definition['kind']) {
            'integer' => [static function (string $attribute, mixed $value, \Closure $fail) use ($definition): void {
                if (!IntegerValue::valid($value, $definition['integerBits'] ?? 64, $definition['unsigned'])) {
                    $fail(__('The value must be an integer in the allowed range.'));
                }
            }],
            'decimal' => [static function (string $attribute, mixed $value, \Closure $fail) use ($definition): void {
                if ((!is_string($value) && !is_int($value))
                    || !preg_match('/\A(-?)([0-9]+)(?:\.([0-9]+))?\z/', (string) $value, $parts)
                    || ($definition['unsigned'] && $parts[1] === '-')
                    || ($definition['scale'] !== null && strlen($parts[3] ?? '') > $definition['scale'])
                    || ($definition['precision'] !== null
                        && strlen(ltrim($parts[2], '0')) > $definition['precision'] - $definition['scale'])) {
                    $fail(__('The value exceeds the allowed decimal precision or scale.'));
                }
            }],
            'float' => ['numeric', ...($definition['unsigned'] ? ['min:0'] : [])],
            'boolean' => ['boolean'],
            'json' => ['string', 'json'],
            'date' => ['date_format:Y-m-d'],
            'time' => ['date_format:H:i:s'],
            'datetime' => [static function (string $attribute, mixed $value, \Closure $fail): void {
                if (!is_string($value) || !preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)\z/', $value)) {
                    $fail(__('Use a datetime with a timezone offset.'));

                    return;
                }
                try {
                    new DateTimeImmutable($value);
                    if (DateTimeImmutable::getLastErrors() === false) {
                        return;
                    }
                } catch (\Exception) {
                    // Invalid date or timezone.
                }
                $fail(__('The datetime is invalid.'));
            }],
            'uuid' => ['uuid'],
            'ulid' => ['ulid'],
            'enum' => [Rule::in($definition['choices'])],
            default => ['string', ...($definition['length'] === null ? [] : ['max:'.$definition['length']])],
        };
    }

    private function related(Model $model, string $name, mixed $value, array $relation, bool $lock): bool
    {
        $controller = $this->controller();
        $query = $model->getConnection()->table($relation['table']);
        $admin = $controller->admin($this);
        $scope = $controller->scope($admin);
        $allowed = true;
        if ($scope !== null) {
            $query->where(function (\Illuminate\Database\Query\Builder $restricted) use ($scope, $admin, $name, &$allowed): void {
                $allowed = $scope->constrainRelation($restricted, $admin, $name);
            });
        }
        if (!$allowed) {
            return false;
        }
        $query->where($relation['column'], $value);

        return $lock ? $query->lockForUpdate()->first([$relation['column']]) !== null : $query->exists();
    }

    private function controller(): GeneratedCrud
    {
        return app(static::CONTROLLER);
    }
}
