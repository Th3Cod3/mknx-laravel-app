# Repository layout

Use the existing domain and namespace. The plan editor illustrates the boundaries:

| Responsibility | Location |
| --- | --- |
| Web, settings and console entry points | `routes/web.php`, `routes/settings.php`, `routes/console.php` |
| Request validation | `app/Http/Requests/Memberships/StorePlanRequest.php` |
| Endpoint coordination | `app/Http/Controllers/Memberships/PlanController.php` |
| Persistence | `app/Models/Memberships/Plan.php` |
| Page data | `app/Http/Resources/Memberships/PlanResource.php` |
| Inertia page | `resources/js/pages/memberships/Plans.vue` |
| Table and editor | `resources/js/components/tables/memberships/PlanTable.vue`, `resources/js/components/modals/memberships/PlanFormModal.vue` |
| Shared display logic | `resources/js/composables/memberships/usePlanDisplay.ts` |
| Endpoint coverage | `tests/Feature/Http/Controllers/Memberships/PlanController/IndexTest.php` |

Use singular StudlyCase model names. Name related classes `{Model}Controller`, `{Action}{Model}Request`,
`{Model}Resource` or `{Model}SimpleResource`. Group policies and observers with their model domain.
Use PascalCase Vue components and keep shared request logic in composables.
Keep reusable business operations under `app/Actions/{Domain}` or `app/Services/{Domain}`. Put shared page
layouts under `resources/js/layouts`, utility functions under `resources/js/lib` and shared types under
`resources/js/types`. Generate Wayfinder files from Laravel definitions.
