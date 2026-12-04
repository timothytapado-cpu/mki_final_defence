# ---- Build the React client ----
FROM node:22-alpine AS client
WORKDIR /app/client
COPY client/package*.json ./
RUN npm ci
COPY client/ ./
RUN npm run build

# ---- Build the Express API ----
FROM node:22-alpine AS server
WORKDIR /app/server
COPY server/package*.json ./
RUN npm ci
COPY server/ ./
RUN npm run build && npm prune --omit=dev

# ---- Runtime: one container serves the API and the built client ----
FROM node:22-alpine
ENV NODE_ENV=production PORT=4000 CLIENT_DIST=/app/client/dist UPLOAD_DIR=/data/uploads
WORKDIR /app/server
COPY --from=server /app/server/node_modules ./node_modules
COPY --from=server /app/server/dist ./dist
COPY --from=server /app/server/package.json ./
COPY --from=client /app/client/dist /app/client/dist
RUN mkdir -p /data/uploads && chown -R node:node /data
USER node
EXPOSE 4000
CMD ["node", "dist/index.js"]
