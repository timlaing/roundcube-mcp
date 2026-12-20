# SQLite schema notes

The initial schema lives in `../sqlite.initial.sql` and creates the plugin's
schema-version table (roadmap R03). Feature tables arrive with R04-R06.
Migrations must stay transactional and portable across the three supported
engines.
