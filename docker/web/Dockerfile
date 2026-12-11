FROM node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS build

WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM nginx:alpine@sha256:15306c4d74667b1bc983f3683fd35331b2eceb1325c860df6905b568b3a0ebbb

# curl is used by the production TLS healthcheck (BusyBox wget has no
# --no-check-certificate).
RUN apk add --no-cache curl

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/production.conf /etc/nginx/production.conf
COPY docker/nginx/snippets/ /etc/nginx/snippets/
COPY --from=build /app/dist /srv/frontend/dist

EXPOSE 80
