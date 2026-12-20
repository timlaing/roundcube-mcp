# MySQL/MariaDB schema notes

The initial schema lives in `../mysql.initial.sql` and creates the plugin's
schema-version table (roadmap R03). Feature tables arrive with R04-R06.
Keep every statement portable between MySQL and MariaDB; `rcube_db` applies
the configured Roundcube table prefix automatically.
