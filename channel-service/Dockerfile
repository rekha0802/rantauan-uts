FROM python:3.13-slim
WORKDIR /app
COPY app.py ./
COPY public ./public
RUN useradd --uid 10001 --create-home channel && mkdir /data && chown channel:channel /data
USER channel
ENV HOST=0.0.0.0 PORT=8002 DB_PATH=/data/channel.sqlite3 PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
EXPOSE 8002
CMD ["python", "app.py"]
