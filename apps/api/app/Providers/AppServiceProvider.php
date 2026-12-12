<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FaqArticle;
use App\Models\ServiceOrder;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Policies\AttachmentPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\FaqArticlePolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\SlaPolicyPolicy;
use App\Policies\TagPolicy;
use App\Policies\TicketPolicy;
use App\Policies\TicketTimelinePolicy;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Tags\Tag;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(FaqArticle::class, FaqArticlePolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(SlaPolicy::class, SlaPolicyPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(ServiceOrder::class, ServiceOrderPolicy::class);
        Gate::policy(TicketTimeline::class, TicketTimelinePolicy::class);

        // Public aliases of the models that can receive attachments (stored in attachments.attachable_type).
        Relation::morphMap((array) config('attachments.attachables', []));
    }
}
