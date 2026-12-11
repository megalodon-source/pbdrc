; Konfigurasi PHP-FPM ringan untuk PBDRC di Termux Android
; Template ini dirender otomatis oleh scripts/start.sh ke run/php-fpm.conf
; Target RAM idle < 150 MB (NFR-03) sambil mendukung beberapa klien SSE bersamaan

[global]
pid = __APP_DIR__/run/php-fpm.pid
error_log = __APP_DIR__/logs/php-fpm.log
log_level = warning
daemonize = yes

[pbdrc]
listen = __APP_DIR__/run/php-fpm.sock
listen.mode = 0660

pm = dynamic
pm.max_children = 16
pm.start_servers = 2
pm.min_spare_servers = 2
pm.max_spare_servers = 6
pm.process_idle_timeout = 30s
pm.max_requests = 200

clear_env = no
catch_workers_output = yes
request_terminate_timeout = 60s
