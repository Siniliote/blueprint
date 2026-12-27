#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then

	# Allow both root (FrankenPHP) and nonroot (CLI / Castor) to write to var/ in dev
	if [ "$APP_ENV" = 'dev' ] && command -v setfacl >/dev/null 2>&1 && id nonroot >/dev/null 2>&1; then
		mkdir -p var
		setfacl -R -m u:nonroot:rwX -m u:root:rwX var
		setfacl -dR -m u:nonroot:rwX -m u:root:rwX var
	fi

	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		if [ "$APP_ENV" = 'dev' ] && [ "$(id -u)" = '0' ] && command -v setpriv >/dev/null 2>&1; then
			APP_UID=$(stat -c '%u' /app 2>/dev/null || echo 0)
			APP_GID=$(stat -c '%g' /app 2>/dev/null || echo 0)
		else
			APP_UID=0
			APP_GID=0
		fi

		if [ "$APP_UID" != '0' ] && [ "$APP_GID" != '0' ]; then
			CACHE_DIR="${COMPOSER_CACHE_DIR:-/tmp/composer-cache}"
			mkdir -p var /tmp/composer-home "$CACHE_DIR"
			chown "$APP_UID:$APP_GID" /tmp/composer-home "$CACHE_DIR"
			if command -v setfacl >/dev/null 2>&1; then
				setfacl -R -m "u:${APP_UID}:rwX" var
				setfacl -dR -m "u:${APP_UID}:rwX" var
			else
				chown -R "$APP_UID:$APP_GID" var
			fi
			HOME=/tmp/composer-home \
			COMPOSER_HOME=/tmp/composer-home \
			COMPOSER_CACHE_DIR="$CACHE_DIR" \
				setpriv --reuid="$APP_UID" --regid="$APP_GID" --clear-groups \
				composer install --prefer-dist --no-progress --no-interaction
		else
			composer install --prefer-dist --no-progress --no-interaction
		fi
	fi

	# Display information about the current project
	# Or about an error in project initialization
	php bin/console -V

	if grep -q ^DATABASE_URL= .env; then
		echo 'Waiting for database to be ready...'
		ATTEMPTS_LEFT_TO_REACH_DATABASE=60
		until [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ] || DATABASE_ERROR=$(php bin/console dbal:run-sql -q "SELECT 1" 2>&1); do
			if [ $? -eq 255 ]; then
				# If the Doctrine command exits with 255, an unrecoverable error occurred
				ATTEMPTS_LEFT_TO_REACH_DATABASE=0
				break
			fi
			sleep 1
			ATTEMPTS_LEFT_TO_REACH_DATABASE=$((ATTEMPTS_LEFT_TO_REACH_DATABASE - 1))
			echo "Still waiting for database to be ready... Or maybe the database is not reachable. $ATTEMPTS_LEFT_TO_REACH_DATABASE attempts left."
		done

		if [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ]; then
			echo 'The database is not up or not reachable:'
			echo "$DATABASE_ERROR"
			exit 1
		else
			echo 'The database is now ready and reachable'
		fi

		if find ./src/Migrations -iname '*.php' -print -quit | grep --quiet .; then
			php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing --allow-no-migration
		fi
	fi

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
