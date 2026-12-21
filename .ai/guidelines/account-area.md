## Account area

Personal settings live in the Account cluster (`App\Filament\Member\Clusters\Account`) in the Member panel: Details, Feeds, Notifications, Security and Your data, under `/account/`. Add new personal settings pages to that cluster rather than as user-menu items. The user menu has one Account entry, and Teams and Admin link to it. When a page moves, add a permanent redirect from its old URL in `routes/web.php`.
