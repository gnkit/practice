# Custom Gotenberg image with genuine Times New Roman for order PDFs (116).
# The stock image ships Liberation Serif only; LibreOffice substitutes it for
# "Times New Roman", so PDFs embed Liberation Serif instead of TNR.
# Fonts come from Debian contrib ttf-mscorefonts-installer (Microsoft core
# fonts, downloaded from SourceForge at build time). Build this image on the
# deploy host and keep it local: do not push it to a public registry (the MS
# core fonts license permits use, not redistribution).
FROM gotenberg/gotenberg:8@sha256:53073e798c8ef39ea2187e44cb67bab77894ea2509100b94c4fe3b461f7b2996

USER root

# ttf-mscorefonts-installer lives in Debian contrib; accept the MS EULA via
# debconf preseed so the build stays non-interactive.
RUN sed -i 's/^Components: main$/Components: main contrib/' /etc/apt/sources.list.d/debian.sources \
    && echo "ttf-mscorefonts-installer msttcorefonts/accepted-mscorefonts-eula select true" \
        | debconf-set-selections \
    && apt-get update \
    && apt-get install -y --no-install-recommends ttf-mscorefonts-installer \
    && rm -rf /var/lib/apt/lists/* \
    && fc-cache -f

USER gotenberg
