<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Roles available inside a tenant, with their permission matrix.
 */
enum UserRole: string
{
    case ADMIN = 'admin';
    case AGENT = 'agent';
    case TECHNICIAN = 'technician';
    case CLIENT = 'client';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, static::cases());
    }

    /**
     * @return list<TenantPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            static::ADMIN => TenantPermission::cases(),
            static::AGENT => [
                TenantPermission::TICKETS_VIEW_ANY,
                TenantPermission::TICKETS_CREATE,
                TenantPermission::TICKETS_UPDATE,
                TenantPermission::TICKETS_ASSIGN,
                TenantPermission::TICKETS_REPLY_PUBLIC,
                TenantPermission::TICKETS_REPLY_INTERNAL,
                TenantPermission::TICKETS_CONVERT_TO_OS,
                TenantPermission::SERVICE_ORDERS_VIEW_ANY,
                TenantPermission::SERVICE_ORDERS_CREATE,
                TenantPermission::SERVICE_ORDERS_ASSIGN,
                TenantPermission::SERVICE_ORDERS_CANCEL,
                TenantPermission::CUSTOMERS_VIEW_ANY,
                TenantPermission::DEPARTMENTS_VIEW_ANY,
                TenantPermission::CATEGORIES_VIEW_ANY,
                TenantPermission::TAGS_VIEW_ANY,
                TenantPermission::TAGS_CREATE,
                TenantPermission::ATTACHMENTS_VIEW,
                TenantPermission::ATTACHMENTS_UPLOAD,
                TenantPermission::SERVICE_RECORDS_VIEW,
                TenantPermission::SERVICE_RECORDS_CREATE,
                TenantPermission::SLA_VIEW,
                TenantPermission::FAQ_VIEW,
            ],
            static::TECHNICIAN => [
                TenantPermission::TICKETS_REPLY_INTERNAL,
                TenantPermission::SERVICE_ORDERS_VIEW_ASSIGNED,
                TenantPermission::SERVICE_ORDERS_EXECUTE,
                TenantPermission::DEPARTMENTS_VIEW_ANY,
                TenantPermission::CATEGORIES_VIEW_ANY,
                TenantPermission::TAGS_VIEW_ANY,
                TenantPermission::ATTACHMENTS_VIEW,
                TenantPermission::ATTACHMENTS_UPLOAD,
                TenantPermission::FAQ_VIEW,
            ],
            static::CLIENT => [
                TenantPermission::TICKETS_VIEW_OWN,
                TenantPermission::TICKETS_CREATE,
                TenantPermission::TICKETS_REPLY_PUBLIC,
                TenantPermission::SERVICE_ORDERS_VIEW_OWN,
                TenantPermission::CATEGORIES_VIEW_ANY,
                TenantPermission::ATTACHMENTS_VIEW,
                TenantPermission::ATTACHMENTS_UPLOAD,
                TenantPermission::FAQ_VIEW,
            ],
        };
    }
}
