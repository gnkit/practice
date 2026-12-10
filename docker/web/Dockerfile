FROM node:24-alpine AS build

WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM nginx:alpine

# curl is used by the production TLS healthcheck (BusyBox wget has no
# --no-check-certificate).
RUN apk add --no-cache curl

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/production.conf /etc/nginx/production.conf
COPY docker/nginx/snippets/ /etc/nginx/snippets/
COPY --from=build /app/dist /srv/frontend/dist

EXPOSE 80
