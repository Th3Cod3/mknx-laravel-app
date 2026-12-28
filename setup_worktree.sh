#!/usr/bin/env bash
set -Eeuo pipefail
trap 'echo "Setup failed at line $LINENO; stopping." >&2' ERR

# Project-specific settings for this Laravel/Compose setup.
app_host=mknx.localhost
web_service=web
db_service=db

force=false
mode=setup

show_usage() {
    cat <<EOF
Usage: ${0##*/} [--force] [--acl]

  --acl           Runtime ACLs only; keep .env files and cached config untouched.
  --force         Skip confirmation prompts.
EOF
}

die() {
    echo "$1" >&2
    exit "${2:-1}"
}

parse_arguments() {
    local argument acl=false
    for argument in "$@"; do
        case "$argument" in
        --acl) acl=true ;;
        --force) force=true ;;
        --help | -h)
            show_usage
            exit 0
            ;;
        *)
            echo "Unknown option: $argument" >&2
            show_usage >&2
            exit 2
            ;;
        esac
    done
    if [[ $acl == true ]]; then
        mode=acl
    fi
}

check_dependencies() {
    local dependency
    local -a dependencies=(git docker)
    case "$mode" in
    setup) dependencies+=(setfacl ss cat) ;;
    acl) dependencies+=(setfacl) ;;
    esac
    for dependency in "${dependencies[@]}"; do
        command -v "$dependency" >/dev/null || die "Missing prerequisite: $dependency"
    done
}

initialize_worktree() {
    # Target the calling terminal's checkout, even if this script lives elsewhere.
    cd -- "$(git rev-parse --show-toplevel)"
    [[ $(git rev-parse --absolute-git-dir) != $(git rev-parse --path-format=absolute --git-common-dir) ]] ||
        die "Run this setup from a linked worktree, not the main checkout."

    # The path-based project also isolates the database volume from other worktrees.
    project="worktree-$(pwd -P | cksum | cut -d ' ' -f 1)"
    export COMPOSE_PROJECT_NAME="$project"
    compose=(docker compose --project-name "$project" --env-file .env -f docker-compose.yml)
    host_uid=$(id -u)
    host_gid=$(id -g)
    container_home="/tmp/home-$host_uid"
}

validate_regular_files() {
    local file
    for file in "$@"; do
        if [[ -L $file || (-e $file && ! -f $file) ]]; then
            die "Refusing to use $file: expected a regular file, not a symlink or directory."
        fi
    done
}

validate_environment_files() {
    [[ $mode != acl ]] || return 0
    validate_regular_files .env
    if [[ $mode == setup ]]; then
        validate_regular_files .env.testing
        [[ ! -e bootstrap/cache/config.php ]] || die "Remove the worktree's cached Laravel configuration before setup."
    fi
}

find_available_port_suffix() {
    local listening_ports docker_ports number candidate available prefix port

    # Docker can publish ports without a host-side listening process.
    listening_ports=$(ss -H -ltn) || return
    docker_ports=$(docker ps --format '{{.Ports}}') || return

    for number in {0..99}; do
        candidate=$(printf '%02d' "$number")
        available=true
        for prefix in "$@"; do
            port="${prefix}${candidate}"
            if grep -qE ":${port}[[:space:]]" <<<"$listening_ports" ||
                grep -qE ":${port}->" <<<"$docker_ports"; then
                available=false
                break
            fi
        done
        if [[ $available == true ]]; then
            printf '%s\n' "$candidate"
            return 0
        fi
    done

    echo "No available port set found (00–99)." >&2
    return 1
}

wait_for_mariadb() {
    local attempt

    echo "Waiting for MariaDB (up to 120 seconds)..."
    for attempt in {1..60}; do
        if "${compose[@]}" exec -T "$db_service" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mariadb -uroot -e "SELECT 1"' >/dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done

    die "MariaDB did not become ready; stopping before migrations."
}

confirm_setup() {
    local confirmation

    if [[ $force == true ]]; then
        echo "Continuing without confirmation (--force)."
        return 0
    fi

    if read -r -p "$1 [y/N] " confirmation; then
        case "$confirmation" in
        [Yy] | [Yy][Ee][Ss]) return 0 ;;
        esac
    fi
    echo "Cancelled."
    exit 0
}

get_env_value() {
    local value
    value=$(sed -n "s/^$2=//p" "$1" | tail -n 1) || return
    value=${value%$'\r'}
    if [[ $value == \"*\" || $value == \'*\' ]]; then
        value=${value:1:-1}
    fi
    printf '%s\n' "$value"
}

validate_env_project() {
    [[ $(get_env_value .env COMPOSE_PROJECT_NAME) == "$project" ]] ||
        die "The existing .env does not belong to this worktree's Compose project; stopping."
}

create_env_file() {
    local source=$1 destination=$2 entry keys=
    shift 2
    validate_regular_files "$destination"
    [[ ! -f $destination ]] || return 0
    [[ -f $source && -r $source ]] || die "Cannot create $destination: $source is not a readable file."
    for entry in "$@"; do
        keys+="${keys:+|}${entry%%=*}"
    done
    (
        set -o noclobber
        {
            sed -E "/^(# *)?($keys)=/d" "$source"
            printf '\n'
            printf '%s\n' "$@"
        } >"$destination"
    )
}

get_web_container() {
    local container mount_source

    container=$(docker ps --quiet --filter "label=com.docker.compose.project=$project" --filter "label=com.docker.compose.service=$web_service" --filter status=running) || return
    [[ -n $container && $container != *$'\n'* ]] ||
        die "Expected one running web container for this worktree; start it before continuing."
    mount_source=$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}' "$container") || return
    [[ $mount_source == "$(pwd -P)" ]] ||
        die "The web container's /var/www/html mount does not match this worktree; stopping."

    printf '%s\n' "$container"
}

acl_permissions() {
    local container directory web_uid
    container=$(get_web_container) || return

    for directory in storage bootstrap bootstrap/cache; do
        [[ ! -L $directory ]] || die "Refusing to change runtime ACLs through symlink: $directory"
    done
    web_uid=$(docker exec --user "$host_uid:$host_gid" "$container" id -u www-data) || return

    echo "Applying runtime ACLs only to storage and bootstrap/cache; leaving ownership unchanged."

    # Access ACLs cover existing paths; directory defaults cover future children.
    find -P storage bootstrap/cache -type d -exec setfacl -m "u:$host_uid:rwx,u:$web_uid:rwx,d:u:$host_uid:rwx,d:u:$web_uid:rwx" -- {} +
    find -P storage bootstrap/cache -type f -exec setfacl -m "u:$host_uid:rw-,u:$web_uid:rw-" -- {} +
    echo "Runtime ACLs updated."
}

prepare_environment() {
    local existing_containers existing_volumes confirmation= key value suffix
    existing_containers=$(docker ps -aq --filter "label=com.docker.compose.project=$project")
    existing_volumes=$(docker volume ls -q --filter "label=com.docker.compose.project=$project")

    if [[ -f .env ]]; then
        validate_env_project
        echo "An existing setup was found. Environment files, ports, and keys will be preserved."
        confirmation="Continue setup?"
    elif [[ -n $existing_containers || -n $existing_volumes || -f .env.testing ]]; then
        echo "Existing setup data was found without .env."
        echo "Recovery will create .env from .env.example and keep the existing database volume."
        echo "The old application key and custom settings cannot be recovered. A new key will be generated."
        echo "Existing encrypted data may become unreadable, and sessions may be invalidated."
        echo "New available ports will be selected; Compose may recreate containers."
        confirmation="Recreate missing .env and continue?"
    fi
    if [[ -n $confirmation ]]; then
        echo "Dependencies, pending migrations, seeders, and development permissions will run again."
        confirm_setup "$confirmation"
    fi

    if [[ -f .env ]]; then
        for key in DB_DOCKER_PORT DB_PORT_PHPMYADMIN HTTP_PORT HMR_PORT; do
            value=$(get_env_value .env "$key")
            if [[ ! $value =~ ^[0-9]{1,5}$ ]] || ((10#$value < 1024 || 10#$value > 65535)); then
                die "Missing or invalid $key in the existing .env; stopping."
            fi
            printf -v "$key" '%s' "$value"
            export "$key"
        done
        APP_URL=$(get_env_value .env APP_URL)
        VITE_APP_URL=$(get_env_value .env VITE_APP_URL)
        [[ -n $APP_URL && -n $VITE_APP_URL ]] || die "Missing APP_URL or VITE_APP_URL in the existing .env; stopping."
    else
        suffix=$(find_available_port_suffix 234 270 281 291)
        export DB_DOCKER_PORT="234$suffix" DB_PORT_PHPMYADMIN="270$suffix" HTTP_PORT="281$suffix" HMR_PORT="291$suffix"
        APP_URL="http://$app_host:$HTTP_PORT"
        VITE_APP_URL="http://$app_host:$HMR_PORT"
        create_env_file .env.example .env \
            "COMPOSE_PROJECT_NAME=$project" "DB_DOCKER_PORT=$DB_DOCKER_PORT" \
            "DB_PORT_PHPMYADMIN=$DB_PORT_PHPMYADMIN" "HTTP_PORT=$HTTP_PORT" "HMR_PORT=$HMR_PORT" \
            "APP_URL=$APP_URL" "VITE_APP_URL=$VITE_APP_URL"
    fi

    # Match phpunit.xml: tests use an isolated in-memory SQLite database.
    create_env_file .env .env.testing \
        APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_SOCKET= \
        CACHE_STORE=array SESSION_DRIVER=array
}

run_web_setup() {
    local web_setup
    web_setup=$(
        cat <<'BASH'
    if [[ -L $HOME ]]; then
        echo "Refusing to use a symlink as the container HOME: $HOME" >&2
        exit 1
    fi
    (umask 077; mkdir -p -- "$HOME")
    if [[ ! -O $HOME || ! -w $HOME ]]; then
        echo "Container HOME must be owned and writable by the current UID: $HOME" >&2
        exit 1
    fi
    COMPOSER_MEMORY_LIMIT=-1 composer install --no-interaction
    php artisan config:clear --no-interaction
    if ! grep -qE "^APP_KEY=.+$" .env; then
        php artisan key:generate --no-interaction
    fi
    if ! grep -qE "^APP_KEY=.+$" .env.testing; then
        php artisan key:generate --env=testing --no-interaction
    fi
    php artisan migrate --seed --no-interaction
    if [[ ! -L public/storage ]]; then
        php artisan storage:link --no-interaction
    fi
    PUPPETEER_SKIP_DOWNLOAD=true pnpm install --frozen-lockfile

    # DatabaseSeeder includes PermissionsSeeder for this application.
BASH
    )

    "${compose[@]}" exec -T --user "$host_uid:$host_gid" --env "HOME=$container_home" "$web_service" bash -e -c "$web_setup"
}

setup_worktree() {
    prepare_environment
    # Pre-create devtools storage so Apache does not create it with a restrictive ACL mask.
    mkdir -p .docker/logs/apache .docker/xdebug storage/framework/{cache/data,sessions,views} \
        storage/{logs,inertia-devtools} bootstrap/cache
    "${compose[@]}" up -d

    # Apply shared runtime access before CLI writes, then normalize it afterward.
    acl_permissions
    wait_for_mariadb
    run_web_setup
    acl_permissions

    echo "Worktree setup complete."
    echo "Application: $APP_URL"
    echo "phpMyAdmin: http://localhost:$DB_PORT_PHPMYADMIN"
    echo "For development: docker compose exec $web_service composer dev"
}

main() {
    parse_arguments "$@"
    check_dependencies
    initialize_worktree
    validate_environment_files
    if [[ $mode != acl ]]; then
        docker compose version >/dev/null
    fi
    docker info >/dev/null

    case "$mode" in
    acl) acl_permissions ;;
    setup) setup_worktree ;;
    esac
}

main "$@"
