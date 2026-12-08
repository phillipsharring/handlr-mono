FROM node:22-alpine

# VitePress reads git history for "Last updated"; the repo is bind-mounted
# from the Mac, so git needs to trust it.
RUN apk add --no-cache git && git config --system --add safe.directory '*'

WORKDIR /app

EXPOSE 5173

# npm ci, not install: never rewrites package-lock.json.
CMD ["sh", "-c", "npm ci --no-audit --no-fund && npm run dev -w docs -- --host 0.0.0.0 --port 5173"]
