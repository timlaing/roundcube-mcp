# Synthetic replica of an Ubuntu 26.04.1 VPS running Roundcube 1.6.11.
# Development/testing only: never point at real mail or a real Roundcube install.
FROM ubuntu:26.04@sha256:a8417def3fc37c2d8cf513fe69ef871d415a45a27847779fae461c5047710edd

ENV DEBIAN_FRONTEND=noninteractive
ENV RC_VERSION=1.6.11

RUN apt-get update && apt-get install -y --no-install-recommends \
        apache2 \
        ca-certificates \
        composer \
        curl \
        libapache2-mod-php \
        php \
        php-curl \
        php-gd \
        php-intl \
        php-mbstring \
        php-mysql \
        php-sqlite3 \
        php-xml \
        openssl \
        php-zip \
        sqlite3 \
        unzip \
    && rm -rf /var/lib/apt/lists/*

RUN curl -fsSL \
        "https://github.com/roundcube/roundcubemail/releases/download/${RC_VERSION}/roundcubemail-${RC_VERSION}-complete.tar.gz" \
        -o /tmp/roundcube.tar.gz \
    && mkdir -p /var/www/roundcube /var/roundcube/db \
    && tar -xzf /tmp/roundcube.tar.gz --strip-components=1 -C /var/www/roundcube \
    && rm -f /tmp/roundcube.tar.gz \
    && chown -R www-data:www-data /var/roundcube/db /var/www/roundcube

RUN a2enmod rewrite headers \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/roundcube|' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/roundcube>\n    AllowOverride All\n    Require all granted\n    CGIPassAuth On\n</Directory>\n' \
        > /etc/apache2/conf-available/roundcube.conf \
    && a2enconf roundcube

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
