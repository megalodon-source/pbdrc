# Konfigurasi nginx untuk PBDRC di Termux Android
# Template ini dirender otomatis oleh scripts/start.sh ke run/nginx.conf

worker_processes 1;
pid __APP_DIR__/run/nginx.pid;
error_log __APP_DIR__/logs/nginx-error.log warn;

events {
    worker_connections 128;
}

http {
    include __MIME_TYPES__;
    default_type application/octet-stream;

    access_log __APP_DIR__/logs/nginx-access.log;
    sendfile on;
    tcp_nopush on;
    tcp_nodelay on;
    keepalive_timeout 65;
    server_tokens off;

    client_body_temp_path __APP_DIR__/run/nginx_tmp/body;
    proxy_temp_path       __APP_DIR__/run/nginx_tmp/proxy;
    fastcgi_temp_path     __APP_DIR__/run/nginx_tmp/fastcgi;
    uwsgi_temp_path       __APP_DIR__/run/nginx_tmp/uwsgi;
    scgi_temp_path        __APP_DIR__/run/nginx_tmp/scgi;

    gzip on;
    gzip_types text/plain text/css application/javascript application/json;
    gzip_min_length 512;

    server {
        listen 127.0.0.1:8080;
        server_name pbdrc.wisanggeni.my.id localhost 127.0.0.1;

        root __APP_DIR__/public;
        index index.html;

        # Endpoint SSE (realtime push tanpa buffering)
        location = /api/events {
            gzip off;
            chunked_transfer_encoding on;
            fastcgi_buffering off;
            fastcgi_cache off;
            fastcgi_read_timeout 65s;
            fastcgi_keep_conn on;

            include __FASTCGI_PARAMS__;
            fastcgi_param SCRIPT_FILENAME __APP_DIR__/api/events.php;
            fastcgi_param SCRIPT_NAME /api/events.php;
            fastcgi_pass unix:__APP_DIR__/run/php-fpm.sock;
        }

        # Endpoint REST API PHP
        location ^~ /api {
            include __FASTCGI_PARAMS__;
            fastcgi_param SCRIPT_FILENAME __APP_DIR__/public/api/index.php;
            fastcgi_param SCRIPT_NAME /api/index.php;
            fastcgi_pass unix:__APP_DIR__/run/php-fpm.sock;
        }

        # File statis frontend (SPA)
        location / {
            try_files $uri $uri/ /index.html;
        }

        # Blokir akses file tersembunyi
        location ~ /\. {
            deny all;
            return 404;
        }
    }
}
