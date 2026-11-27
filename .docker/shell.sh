#!/usr/bin/env bash
set -Eeuo pipefail

show_usage() {
    cat <<EOF
Usage: bash .docker/shell.sh

Open an interactive web-container shell as your current host UID/GID.
Uses a writable, per-UID container HOME and the checkout's shared .bashrc.
No account creation or project permission changes are performed.
Run from inside the checkout.
EOF
}

if [[ $# -gt 0 ]]; then
    if [[ $# -eq 1 && ( $1 == --help || $1 == -h ) ]]; then
        show_usage
        exit 0
    fi
    show_usage >&2
    exit 2
fi

for dependency in git docker id cat; do
    command -v "$dependency" >/dev/null || {
        echo "Missing prerequisite: $dependency" >&2
        exit 1
    }
done

host_uid=$(id -u)
host_gid=$(id -g)
if [[ $host_uid == 0 ]]; then
    echo "Run this helper as your normal host user, without sudo." >&2
    exit 1
fi

root=$(git rev-parse --show-toplevel)
cd -- "$root"
if [[ ! -f docker-compose.yml ]]; then
    echo "This checkout is missing docker-compose.yml." >&2
    exit 1
fi

bootstrap=$(cat <<'BASH'
    if [[ -L $HOME ]]; then
        echo "Refusing to use a symlink as the container HOME: $HOME" >&2
        exit 1
    fi
    (umask 077; mkdir -p -- "$HOME")
    if [[ ! -O $HOME || ! -w $HOME ]]; then
        echo "Container HOME must be owned and writable by the current UID: $HOME" >&2
        exit 1
    fi
    shared_bashrc=/var/www/html/.docker/.bashrc
    if [[ -f $shared_bashrc && -r $shared_bashrc &&
          ! -e $HOME/.bashrc && ! -L $HOME/.bashrc ]]; then
        ln -s -- "$shared_bashrc" "$HOME/.bashrc"
    fi
    exec bash -i
BASH
)

exec docker compose exec --user "$host_uid:$host_gid" --env "HOME=/tmp/home-$host_uid" web bash -e -c "$bootstrap"
