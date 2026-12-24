root /var/www/html/public;
charset utf-8;
server_tokens off;
client_max_body_size 40m;

add_header X-Content-Type-Options nosniff always;
add_header X-Frame-Options SAMEORIGIN always;
add_header Referrer-Policy strict-origin-when-cross-origin always;

# Named by their contents: kept for good by browsers.
location /build/ {
    expires 1y;
    access_log off;
}

location / {
    try_files $uri /index.php?$query_string;
}

# The only PHP file that runs.
location = /index.php {
    # Looked up again: the app container gets another address when it is replaced.
    resolver 127.0.0.11 valid=10s;
    set $app app:9000;
    fastcgi_pass $app;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /var/www/html/public/index.php;
    fastcgi_param HTTP_PROXY "";
    fastcgi_read_timeout 180s;
    fastcgi_buffers 16 32k;
    fastcgi_buffer_size 64k;
}

location ~ (\.php$|/\.) {
    return 404;
}
