# Boombox documentation

Sample documents for developing and testing EXT:insights, after those of the
Boombox project. `Tests/Playwright/insights.spec.ts` asserts parts of them.

```mermaid
flowchart LR
    phone["Phone"] -- "Bluetooth" --> board["Board"]
    board -- "I2S" --> amp["Amplifier"]
    amp --> speaker["Speakers"]
```

## Hardware

| Document | What it covers |
| --- | --- |
| [Bill of materials](Hardware/BillOfMaterials.md) | Every part |
| [Wiring](Hardware/Wiring.md) | Pin by pin |
| [Assembly and first power-on](Hardware/Assembly.md) | Build order |
| [3D models](Hardware/Models.md) | The printed parts |

## Software

| Document | What it covers |
| --- | --- |
| [Architecture](Software/Architecture.md) | How the parts fit together |
| [Device setup](Software/DeviceSetup.md) | Installing the speaker |
| [Configuration](Software/Configuration.md) | Every setting |
| [Development](Software/Development.md) | Working on the code |
| [Storage](Software/Storage.md) | Cards, sticks and servers |
| [Backup](Software/Backup.md) | Saving and restoring |
| [Accessibility](Software/Accessibility.md) | What the specs check |
| [Using the speaker](Software/Usage.md) | Pairing and playing |
| [Home Assistant](Software/HomeAssistant.md) | The speaker's entities |
| [Recording](Software/Recording.md) | Recording what plays |
| [MQTT](Software/Mqtt.md) | Topics |
| [Prometheus metrics](Software/Metrics.md) | Scraping and a dashboard |
| [Troubleshooting](Software/Troubleshooting.md) | Symptoms and fixes |
