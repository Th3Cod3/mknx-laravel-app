FROM th3cod3/php-laravel:latest

RUN docker-php-ext-install sockets

RUN pnpm dlx playwright@1.64.0 install --with-deps chromium
