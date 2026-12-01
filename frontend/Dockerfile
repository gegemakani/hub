# ── Stage 1 : Build Next.js ──────────────────────────────────────────────────
FROM node:22-alpine AS builder

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci --frozen-lockfile

COPY . .

# Ces variables sont inscrites dans le bundle JS au moment du build.
# Les passer via --build-arg dans docker-compose (ou CLI).
ARG NEXT_PUBLIC_API_URL=http://localhost:8000
ARG NEXT_PUBLIC_REVERB_APP_KEY=dgtt-reverb-key
ARG NEXT_PUBLIC_REVERB_HOST=
ARG NEXT_PUBLIC_REVERB_PORT=8080
ARG NEXT_PUBLIC_REVERB_SCHEME=http
ARG NEXT_PUBLIC_DISPLAY_PASSWORD=dgtt2024
# URL interne Docker : utilisée par next.config.mjs (rewrite côté serveur Node).
# Doit être un ARG build-time car next.config.mjs est compilé lors du build.
ARG INTERNAL_API_URL=http://localhost:8000

ENV NEXT_PUBLIC_API_URL=$NEXT_PUBLIC_API_URL
ENV NEXT_PUBLIC_REVERB_APP_KEY=$NEXT_PUBLIC_REVERB_APP_KEY
ENV NEXT_PUBLIC_REVERB_HOST=$NEXT_PUBLIC_REVERB_HOST
ENV NEXT_PUBLIC_REVERB_PORT=$NEXT_PUBLIC_REVERB_PORT
ENV NEXT_PUBLIC_REVERB_SCHEME=$NEXT_PUBLIC_REVERB_SCHEME
ENV NEXT_PUBLIC_DISPLAY_PASSWORD=$NEXT_PUBLIC_DISPLAY_PASSWORD
ENV INTERNAL_API_URL=$INTERNAL_API_URL

RUN npm run build

# ── Stage 2 : Image de production minimale ───────────────────────────────────
FROM node:22-alpine AS runner

WORKDIR /app

ENV NODE_ENV=production

# Correctifs de sécurité Alpine à chaque build ; npm/npx retirés de l'image
# d'exécution (inutiles pour `node server.js`, source de vulnérabilités)
RUN apk upgrade --no-cache \
 && rm -rf /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/corepack \
           /usr/local/bin/npm /usr/local/bin/npx /usr/local/bin/corepack \
 && addgroup --system --gid 1001 nodejs \
 && adduser  --system --uid 1001 nextjs

COPY --from=builder --chown=nextjs:nodejs /app/.next/standalone ./
COPY --from=builder --chown=nextjs:nodejs /app/.next/static    ./.next/static
COPY --from=builder --chown=nextjs:nodejs /app/public          ./public

USER nextjs

EXPOSE 3000

ENV PORT=3000
ENV HOSTNAME="0.0.0.0"

CMD ["node", "server.js"]
