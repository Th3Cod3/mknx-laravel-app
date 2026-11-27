alias jsd="pnpm dev"
alias jsb="pnpm build"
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
alias patf="php artisan test --filter"

alias cof="composer format && pnpm format:blade && pnpm check:fix"
alias coc="composer format; composer types:check;"
alias cos="composer types:check"
alias coide="composer ide"
alias coa="cof; coc"

alias xdon="export XDEBUG_TRIGGER=1"
alias xdoff="unset XDEBUG_TRIGGER"

alias sera="service apache2 restart"

if [[ $- == *i* && $EUID -eq 0 ]]; then
    cat >&2 <<'EOF'
WARNING: This web-container shell is running as root.
Commands may create root-owned files in your host checkout.
Exit this shell and run this command from your host checkout:
  bash .docker/shell.sh
It uses docker compose exec with your host UID/GID and a writable HOME.
EOF
fi
