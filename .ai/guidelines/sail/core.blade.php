# Laravel Sail

- This project uses Laravel Sail, and its VS Code Dev Container attaches directly to the `laravel.test` Sail service. Follow the command execution context rules above.
- From outside the app container, start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`. Run `vendor/bin/sail open` from a shell with Docker Compose access.
- Inside the app container, run application commands directly. For example: `php artisan migrate`, `composer install`, `npm run dev`, or `php [script]`.
- Outside the app container, prefix app-runtime commands with `vendor/bin/sail`. For example: `vendor/bin/sail artisan migrate`, `vendor/bin/sail composer install`, `vendor/bin/sail npm run dev`, or `vendor/bin/sail php [script]`.
- View all available Sail commands by running `vendor/bin/sail` without arguments.
