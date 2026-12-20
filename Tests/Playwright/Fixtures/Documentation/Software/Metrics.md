# Prometheus metrics

The speaker answers Prometheus on three addresses.

## The board

`node_exporter` listens on `127.0.0.1:9100`; the web server passes it on at
`/metrics/system`.

## Scraping

```yaml
scrape_configs:
  - job_name: boombox
    static_configs:
      - targets: ['boombox.local']
```

## Grafana dashboard

Import [`boombox-grafana-dashboard.json`](boombox-grafana-dashboard.json).

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| No data | Check the target's address |
| 403 | Allow the scraper's address |
