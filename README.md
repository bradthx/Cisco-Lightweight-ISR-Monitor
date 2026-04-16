# Cisco Mon

This project is a small PHP dashboard for monitoring a Cisco 3825 router over SNMP.
It shows live charts for CPU usage and interface traffic, plus current memory usage.
The page requests JSON data from fetch.php every 3 seconds.
The back end reads SNMP values and applies fallback logic for different OID sources.

## Files

1. index.php serves the dashboard page and renders charts with Chart.js.
2. fetch.php polls SNMP values and returns JSON with CPU, memory, and interface counters.
3. config.local.php stores SNMP host and community values for local use.
4. config.local.example.php is the safe template for repository commits.
5. touch is an empty placeholder file.
6. .snmp_cache.json is a local cache file used during data collection.

## Requirements

1. PHP with the SNMP extension enabled.
2. Network access to the target router at 192.168.7.2.
3. A valid SNMP community string configured in config.local.php.

## Security Setup

1. Keep credentials in config.local.php only.
2. Do not commit config.local.php.
3. Commit config.local.example.php so new clones have a template.
4. This repository includes .gitignore rules for config.local.php and .snmp_cache.json.

## Run

1. In this folder run: php -S 0.0.0.0:8000
2. Open: http://localhost:8000/index.php
3. Keep the page open to view refreshed metrics every 3 seconds.

## License

MIT License. See LICENSE for the full text.
