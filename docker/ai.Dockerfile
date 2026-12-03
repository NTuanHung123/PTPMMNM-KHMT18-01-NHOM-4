FROM python:3.11-slim

WORKDIR /app

COPY ai/requirements.txt /app/ai/requirements.txt
RUN pip install --no-cache-dir -r /app/ai/requirements.txt

COPY ai/ /app/ai/

EXPOSE 8001
CMD ["uvicorn", "app:app", "--app-dir", "/app/ai", "--host", "0.0.0.0", "--port", "8001"]
