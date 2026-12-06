FROM civicrm/civicrm:6@sha256:7d6d5c96eaaee87204f21abf6bf93f9cc294243047cd562adee918b32c0656ca

# PHP runs as an Apache module in this image. Keep only prefork enabled.
RUN set -eu; \
    a2dismod mpm_event mpm_worker; \
    a2enmod mpm_prefork; \
    apache2ctl configtest; \
    apache2ctl -M > /tmp/apache-modules; \
    test "$(grep -Ec '^[[:space:]]*mpm_.*_module[[:space:]]' /tmp/apache-modules)" -eq 1; \
    grep -Eq '^[[:space:]]*mpm_prefork_module[[:space:]]' /tmp/apache-modules; \
    rm /tmp/apache-modules

RUN set -eu; \
    mkdir /opt/civicrm-volume-seed; \
    for dir in private public ext; do \
      if [ ! -d "/var/www/html/$dir" ]; then \
        install -d -o www-data -g www-data -m 0755 "/var/www/html/$dir"; \
      fi; \
      mv "/var/www/html/$dir" "/opt/civicrm-volume-seed/$dir"; \
      ln -s "/data/$dir" "/var/www/html/$dir"; \
    done
COPY --chmod=0755 railway-entrypoint.sh /usr/local/bin/railway-entrypoint
ENTRYPOINT ["/usr/local/bin/railway-entrypoint"]
CMD ["apache2-foreground"]
EXPOSE 80
