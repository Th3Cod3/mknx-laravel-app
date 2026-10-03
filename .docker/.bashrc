alias jsd="pnpm dev"
alias jsb="pnpm build"
alias jsp="pnpm prod"
alias jsi="pnpm install"
alias ll="ls -lhA --color"

alias pa="php artisan"
alias pakey="php artisan key:generate"
alias pads="php artisan db:seed"
alias pamf="php artisan migrate:fresh"
alias pamfs="php artisan migrate:fresh --seed"
alias pamr="php artisan migrate:rollback"
alias pam="php artisan migrate"
alias parl="php artisan route:list"
alias pat="php artisan test --parallel --processes=4"
alias pap="php artisan permission:update"
alias patf="php artisan test --filter"

alias cof="composer format; pnpm format:blade; pnpm format"
alias paen="php artisan export:enums; pnpm format"
alias coc="composer check"
alias cos="composer phpstan"
alias coide="composer ide"
alias coa="cof; coc"

alias xdon="export XDEBUG_TRIGGER=1"
alias xdoff="unset XDEBUG_TRIGGER"

alias sera="service apache2 restart"

export LARAVEL_FOLDER="app bootstrap config database public resources routes storage tests vendor"
alias perf='find ${LARAVEL_FOLDER} -type f -print0 | xargs -0 chmod g+rw,u+rw,o+rw'
alias perd='find ${LARAVEL_FOLDER} -type d -print0 | xargs -0 chmod 777'
alias perg='chown -R 1000:www-data ${LARAVEL_FOLDER}'
alias pera="perf; perd; perg"

update_files() {
    if [ ! $(getent passwd container-host) ]; then
        adduser --system --group --uid 1000 container-host
        usermod -aG container-host www-data
        usermod -aG container-host root
        usermod -aG www-data container-host
        usermod -aG root container-host
    fi

    perf
    perd
    perg
    ownl
}
