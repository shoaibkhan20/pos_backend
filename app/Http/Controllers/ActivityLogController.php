<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ActivityLogController extends Controller
{
    /**
     * Return the audit trail as a UI-friendly, filterable activity feed.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', Rule::in([
                'create', 'update', 'delete', 'view', 'login', 'logout', 'sale',
                'restock', 'price_update', 'stock_adjustment',
            ])],
            'model' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\\\\]+$/'],
            'model_id' => ['nullable', 'integer', 'min:1'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ActivityLog::query()
            ->with('user:id,name,email')
            ->when($filters['action'] ?? null, fn (Builder $query, string $action) => $query->where('action_type', $action))
            ->when($filters['model'] ?? null, function (Builder $query, string $model): void {
                $modelClass = str_contains($model, '\\') ? $model : 'App\\Models\\'.Str::studly($model);
                $query->where('model_type', $modelClass);
            })
            ->when($filters['model_id'] ?? null, fn (Builder $query, int $id) => $query->where('model_id', $id))
            ->when($filters['user_id'] ?? null, fn (Builder $query, int $id) => $query->where('user_id', $id))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<=', Carbon::parse($date)->endOfDay()))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest('id');

        $logs = $query->paginate($filters['per_page'] ?? 20)->withQueryString();
        $logs->through(fn (ActivityLog $log) => $this->formatLog($log));

        return response()->json([
            'success' => true,
            'message' => 'Activity logs retrieved successfully.',
            'data' => $logs->items(),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'last_page' => $logs->lastPage(),
                'from' => $logs->firstItem(),
                'to' => $logs->lastItem(),
                'next_page_url' => $logs->nextPageUrl(),
                'previous_page_url' => $logs->previousPageUrl(),
            ],
            'filters' => Arr::except($filters, ['per_page']),
            'errors' => null,
        ]);
    }

    private function formatLog(ActivityLog $log): array
    {
        $meta = $this->removeSensitiveValues($log->meta ?? []);
        $attributes = $meta['attributes'] ?? [];
        $changed = Arr::except($meta['changed'] ?? [], ['updated_at']);
        $modelName = $log->model_type ? Str::headline(class_basename($log->model_type)) : null;

        return [
            'id' => $log->id,
            'title' => $log->title,
            'description' => $log->description,
            'action' => [
                'key' => $log->action_type,
                'label' => Str::headline($log->action_type),
                'color' => $this->actionColor($log->action_type),
            ],
            'actor' => [
                'id' => $log->user?->id,
                'name' => $log->user?->name ?? 'System',
                'email' => $log->user?->email,
            ],
            'subject' => [
                'type' => $modelName,
                'id' => $log->model_id,
                'label' => $this->subjectLabel($attributes, $modelName, $log->model_id),
            ],
            'changes' => collect($changed)->map(fn ($value, string $field) => [
                'field' => $field,
                'label' => Str::headline($field),
                'value' => $value,
            ])->values()->all(),
            'meta' => $meta,
            'request' => [
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
            ],
            'occurred_at' => [
                'iso' => $log->created_at?->toIso8601String(),
                'display' => $log->created_at?->format('M j, Y g:i A'),
                'relative' => $log->created_at?->diffForHumans(),
            ],
        ];
    }

    private function subjectLabel(array $attributes, ?string $modelName, ?int $modelId): string
    {
        foreach (['name', 'title', 'invoice_number', 'reference_number', 'sku', 'email'] as $key) {
            if (filled($attributes[$key] ?? null)) {
                return (string) $attributes[$key];
            }
        }

        return trim(($modelName ?? 'Record').' #'.($modelId ?? 'unknown'));
    }

    private function actionColor(string $action): string
    {
        return match ($action) {
            'create', 'login', 'sale', 'restock' => 'success',
            'update', 'price_update', 'stock_adjustment' => 'warning',
            'delete', 'logout' => 'danger',
            default => 'info',
        };
    }

    private function removeSensitiveValues(array $values): array
    {
        $sensitiveKeys = [
            'password', 'password_confirmation', 'remember_token', 'token', 'api_token',
            'access_token', 'refresh_token', 'secret', 'pin',
        ];

        foreach ($values as $key => $value) {
            if (in_array(Str::lower((string) $key), $sensitiveKeys, true)) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = $this->removeSensitiveValues($value);
            }
        }

        return $values;
    }
}
