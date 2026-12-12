<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

if (!class_exists(CustomerService::class)) {
    /**
     * Manages the customers (served companies) of the current tenant schema.
     */
    final class CustomerService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        /**
         * @param array{search?: string|null, is_active?: bool|null} $filters
         *
         * @return LengthAwarePaginator<int, Customer>
         */
        public static function paginate(array $filters, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = Customer::query()->orderBy('name')->orderBy('id');

            $search = trim((string) ($filters['search'] ?? ''));

            if ($search !== '') {
                $term = '%' . addcslashes($search, '%_\\') . '%';
                $digits = preg_replace('/\D+/', '', $search) ?? '';

                $query->where(static function ($builder) use ($term, $digits): void {
                    $builder->where('name', 'ilike', $term)
                        ->orWhere('email', 'ilike', $term)
                        ->orWhere('contact_name', 'ilike', $term);

                    if ($digits !== '') {
                        $builder->orWhere('document', 'like', '%' . $digits . '%');
                    }
                });
            }

            if (isset($filters['is_active'])) {
                $query->where('is_active', (bool) $filters['is_active']);
            }

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * @param array<string, mixed> $data
         */
        public static function create(array $data): Customer
        {
            return Customer::query()->create($data);
        }

        /**
         * @param array<string, mixed> $data
         */
        public static function update(Customer $customer, array $data): Customer
        {
            $customer->fill($data);
            $customer->save();

            return $customer->refresh();
        }

        /**
         * @throws ValidationException
         */
        public static function delete(Customer $customer): void
        {
            if (static::hasLinkedTickets($customer)) {
                throw ValidationException::withMessages([
                    'customer' => ['The customer has linked tickets and cannot be deleted. Deactivate it instead.'],
                ]);
            }

            $customer->delete();
        }

        /**
         * The tickets table is created by a later task (004-01); until then nothing can be linked.
         */
        public static function hasLinkedTickets(Customer $customer): bool
        {
            if (!Schema::hasTable('tickets')) {
                return false;
            }

            if (!Schema::hasColumn('tickets', 'customer_id')) {
                return false;
            }

            return DB::table('tickets')->where('customer_id', $customer->getKey())->exists();
        }
    }
}
