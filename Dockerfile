FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libicu-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pcntl intl \
 && rm -rf /var/lib/apt/lists/*

RUN apt-get update \
 && apt-get install -y --no-install-recommends ffmpeg python3 python3-pip curl unzip ca-certificates fonts-dejavu-core \
 && python3 -m pip install -U --no-cache-dir --break-system-packages "yt-dlp[default,curl-cffi]" gallery-dl pysocks telethon pillow arabic-reshaper python-bidi \
 && (python3 -m pip install --no-cache-dir --break-system-packages --only-binary=:all: cryptg || true) \
 && ARCH="$(uname -m)" && case "$ARCH" in aarch64|arm64) D=aarch64 ;; *) D=x86_64 ;; esac \
 && curl -fsSL -o /tmp/deno.zip "https://github.com/denoland/deno/releases/latest/download/deno-${D}-unknown-linux-gnu.zip" \
 && unzip -o -q /tmp/deno.zip -d /usr/local/bin && chmod +x /usr/local/bin/deno && rm -f /tmp/deno.zip \
 && yt-dlp --version && gallery-dl --version | head -1 && deno --version | head -1 && ffmpeg -version | head -1 \
 && rm -rf /var/lib/apt/lists/* /root/.cache

RUN ( curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
      && apt-get install -y --no-install-recommends nodejs git \
      && corepack enable \
      && git clone --depth 1 https://github.com/imputnet/cobalt /opt/cobalt-src \
      && cd /opt/cobalt-src && pnpm install --frozen-lockfile --filter=@imput/cobalt-api --prod \
      && test -f /opt/cobalt-src/api/src/cobalt.js && node --version ) \
 || ( echo 'cobalt install skipped' && rm -rf /opt/cobalt-src ); \
    rm -rf /var/lib/apt/lists/* /root/.cache

RUN apt-get update \
 && apt-get install -y --no-install-recommends git build-essential g++ make pkg-config fontconfig fonts-noto fonts-noto-cjk fonts-noto-extra libcairo2-dev libpango1.0-dev libjpeg-dev libgif-dev librsvg2-dev libpixman-1-dev \
 && (node -v 2>/dev/null | grep -q '^v2[2-9]' || (curl -fsSL https://deb.nodesource.com/setup_22.x | bash - && apt-get install -y --no-install-recommends nodejs)) \
 && mkdir -p /usr/local/share/fonts/vazirmatn \
 && curl -fsSL -o /usr/local/share/fonts/vazirmatn/Vazirmatn-Regular.ttf https://raw.githubusercontent.com/rastikerdar/vazirmatn/v33.003/fonts/ttf/Vazirmatn-Regular.ttf \
 && curl -fsSL -o /usr/local/share/fonts/vazirmatn/Vazirmatn-Bold.ttf https://raw.githubusercontent.com/rastikerdar/vazirmatn/v33.003/fonts/ttf/Vazirmatn-Bold.ttf \
 && fc-cache -f \
 && git clone -q --depth 1 https://github.com/LyoSU/quote-api /opt/quote-api && cd /opt/quote-api \
 && rm -rf .git test test-*.js \
 && sed -i 's/^  max: 20,$/  max: 1000000,/' app.js \
 && sed -i "s/app.listen(port, () => {/app.listen(port, '127.0.0.1', () => {/" app.js \
 && npm ci --omit=dev \
 && node -e "require('canvas');require('sharp');console.log('quote-api deps ok')" \
 && rm -rf /var/lib/apt/lists/* /root/.cache /root/.npm

RUN ARCH="$(uname -m)" && case "$ARCH" in aarch64|arm64) N=arm64 ;; *) N=amd64 ;; esac \
 && curl -fsSL -o /tmp/ngrok.tgz "https://bin.equinox.io/c/bNyj1mQVY4c/ngrok-v3-stable-linux-${N}.tgz" \
 && tar -xzf /tmp/ngrok.tgz -C /usr/local/bin ngrok && chmod +x /usr/local/bin/ngrok \
 && rm -f /tmp/ngrok.tgz && ngrok version

RUN { \
      echo 'memory_limit=256M'; \
      echo 'post_max_size=32M'; \
      echo 'date.timezone=Asia/Tehran'; \
      echo 'display_errors=Off'; \
      echo 'log_errors=On'; \
    } > /usr/local/etc/php/conf.d/nullini.ini

WORKDIR /app
COPY . .

RUN find . -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null

ENV LOG_TO_STDERR=1
EXPOSE 8080
CMD ["php", "bot.php"]
