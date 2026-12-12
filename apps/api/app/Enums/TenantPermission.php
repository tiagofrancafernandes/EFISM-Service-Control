<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Every permission that exists inside a tenant schema.
 */
enum TenantPermission: string
{
    case TICKETS_VIEW_ANY = 'tickets.view-any';
    case TICKETS_VIEW_OWN = 'tickets.view-own';
    case TICKETS_CREATE = 'tickets.create';
    case TICKETS_UPDATE = 'tickets.update';
    case TICKETS_ASSIGN = 'tickets.assign';
    case TICKETS_REPLY_PUBLIC = 'tickets.reply-public';
    case TICKETS_REPLY_INTERNAL = 'tickets.reply-internal';
    case TICKETS_CONVERT_TO_OS = 'tickets.convert-to-os';
    case TICKETS_DELETE = 'tickets.delete';

    case SERVICE_ORDERS_VIEW_ANY = 'service-orders.view-any';
    case SERVICE_ORDERS_VIEW_ASSIGNED = 'service-orders.view-assigned';
    case SERVICE_ORDERS_VIEW_OWN = 'service-orders.view-own';
    case SERVICE_ORDERS_CREATE = 'service-orders.create';
    case SERVICE_ORDERS_ASSIGN = 'service-orders.assign';
    case SERVICE_ORDERS_EXECUTE = 'service-orders.execute';
    case SERVICE_ORDERS_CANCEL = 'service-orders.cancel';

    case CUSTOMERS_VIEW_ANY = 'customers.view-any';
    case CUSTOMERS_MANAGE = 'customers.manage';

    case DEPARTMENTS_VIEW_ANY = 'departments.view-any';
    case DEPARTMENTS_MANAGE = 'departments.manage';

    case CATEGORIES_VIEW_ANY = 'categories.view-any';
    case CATEGORIES_MANAGE = 'categories.manage';

    case TAGS_VIEW_ANY = 'tags.view-any';
    case TAGS_CREATE = 'tags.create';
    case TAGS_MANAGE = 'tags.manage';

    case ATTACHMENTS_VIEW = 'attachments.view';
    case ATTACHMENTS_UPLOAD = 'attachments.upload';
    case ATTACHMENTS_MANAGE = 'attachments.manage';

    case SERVICE_RECORDS_VIEW = 'service-records.view';
    case SERVICE_RECORDS_CREATE = 'service-records.create';

    case SLA_VIEW = 'sla.view';
    case SLA_MANAGE = 'sla.manage';

    case FAQ_VIEW = 'faq.view';
    case FAQ_MANAGE = 'faq.manage';

    case USERS_MANAGE = 'users.manage';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $permission): string => $permission->value, static::cases());
    }
}
