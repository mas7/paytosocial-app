# ============================================================
# PayToSocial – Production Docker Image
# Build: multi-stage (deps → builder → runner)
# Base:  node:22-alpine  (matches local Node v22.16)
#
# The frontend only. The Laravel API (backend/) is its own image.
# NEXT_PUBLIC_* vars are BUILD-TIME (baked into the JS bundle).
# Pass them as --build-arg on `docker build` (or in compose.build.args).
# API_URL and LARAVEL_SESSION_COOKIE are read at RUNTIME by the server.
# NEVER put real secrets here or in .env files committed to git.
# ============================================================

# -----------------------------------------------------------
# Stage 1: deps  – install production + dev dependencies
# -----------------------------------------------------------
FROM node:22-alpine AS deps

# libc6-compat is required by some native Node addons on Alpine
RUN apk add --no-cache libc6-compat

WORKDIR /app

# Copy manifests first so the layer cache is reused when only source changes
COPY package.json package-lock.json ./

# Install all deps (including devDependencies needed for `next build`)
RUN npm ci

# -----------------------------------------------------------
# Stage 2: builder – compile the Next.js application
# -----------------------------------------------------------
FROM node:22-alpine AS builder

RUN apk add --no-cache libc6-compat

WORKDIR /app

# ---- Build-time ARGs (NEXT_PUBLIC_* are baked into the bundle) ----

# App URL
ARG NEXT_PUBLIC_APP_URL=http://localhost:3000

# The Laravel API as the browser reaches it (also allowed in the CSP)
ARG NEXT_PUBLIC_API_URL=http://localhost:8000

# Observability (optional)
ARG NEXT_PUBLIC_AXIOM_DATASET
ARG NEXT_PUBLIC_AXIOM_TOKEN
ARG NEXT_PUBLIC_AXIOM_INGEST_ENDPOINT

# Promote ARGs to ENV so Next.js sees them during `next build`
ENV NEXT_PUBLIC_APP_URL=$NEXT_PUBLIC_APP_URL \
    NEXT_PUBLIC_API_URL=$NEXT_PUBLIC_API_URL \
    NEXT_PUBLIC_AXIOM_DATASET=$NEXT_PUBLIC_AXIOM_DATASET \
    NEXT_PUBLIC_AXIOM_TOKEN=$NEXT_PUBLIC_AXIOM_TOKEN \
    NEXT_PUBLIC_AXIOM_INGEST_ENDPOINT=$NEXT_PUBLIC_AXIOM_INGEST_ENDPOINT \
    NODE_ENV=production \
    NEXT_TELEMETRY_DISABLED=1

# Copy deps from stage 1
COPY --from=deps /app/node_modules ./node_modules

# Copy source
COPY . .

# Build the application (produces .next/standalone due to output: 'standalone').
# DOCKER_BUILD=true switches next.config.ts to `output: 'standalone'` — it is gated
# so the normal Turbopack build (Hostinger) is unaffected.
# --webpack is required: Turbopack (enabled by the turbopack:{} config option)
# does not generate middleware.js.nft.json needed for standalone output, causing
# a build failure. Webpack generates all required file-tracing manifests.
ENV DOCKER_BUILD=true
RUN npx next build --webpack

# -----------------------------------------------------------
# Stage 3: runner – minimal production image
# -----------------------------------------------------------
FROM node:22-alpine AS runner

RUN apk add --no-cache libc6-compat curl

WORKDIR /app

ENV NODE_ENV=production \
    NEXT_TELEMETRY_DISABLED=1 \
    PORT=3000 \
    HOSTNAME=0.0.0.0

# Create a non-root user for security
RUN addgroup --system --gid 1001 nodejs \
 && adduser --system --uid 1001 nextjs

# Copy only what the standalone server needs:
#   .next/standalone  – self-contained server + minimal node_modules
#   .next/static      – static JS/CSS chunks (served by the standalone server)
#   public            – public assets served at /
COPY --from=builder --chown=nextjs:nodejs /app/.next/standalone ./
COPY --from=builder --chown=nextjs:nodejs /app/.next/static ./.next/static
COPY --from=builder --chown=nextjs:nodejs /app/public ./public

USER nextjs

EXPOSE 3000

# Liveness check – the app's own /api/health route (no database behind it).
# start-period gives the app time to complete startup before the first check.
HEALTHCHECK --interval=30s --timeout=10s --start-period=40s --retries=3 \
  CMD curl -f http://localhost:3000/api/health || exit 1

# The standalone output places server.js at the root of .next/standalone,
# which is what we copied to WORKDIR /app.
CMD ["node", "server.js"]
