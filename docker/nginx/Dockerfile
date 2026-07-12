FROM nginx:1.31.2-alpine

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public/ /var/www/app/public/
COPY docs/ /var/www/app/docs/

# Uploads are persisted via a named volume mounted at this path in prod.
RUN mkdir -p /var/www/app/public/uploads
