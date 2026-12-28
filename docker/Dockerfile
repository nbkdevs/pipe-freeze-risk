FROM node:22-alpine
LABEL org.opencontainers.image.title="Pipe Freeze Risk Calculator"
LABEL org.opencontainers.image.description="Score residential pipe freeze risk and output winter prevention steps."
LABEL org.opencontainers.image.url="https://waterdamagelakestevens.com/service/burst-pipe-cleanup/"
LABEL org.opencontainers.image.source="https://github.com/nbkdevs/pipe-freeze-risk"
LABEL org.opencontainers.image.licenses="MIT"

WORKDIR /app
COPY calc.js /app/calc.js
ENTRYPOINT ["node", "/app/calc.js"]
