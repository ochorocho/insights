# Wiring

The board sends digital audio to the DAC, which feeds the amplifier. For the
parts see the [bill of materials](BillOfMaterials.md).

## Complete wiring diagram

```mermaid
flowchart LR
    R12["pin 12 · SCLK"] --> BCLK["DAC · BCLK"]
    R35["pin 35 · LRCK"] --> WSEL["DAC · WSEL"]
    R40["pin 40 · SDO"] --> DIN["DAC · DIN"]
    BCLK --> AMP["Amplifier"]
    WSEL --> AMP
    DIN --> AMP
```

## Pins

| Signal | Header pin | Goes to |
| --- | --- | --- |
| SCLK | 12 | BCLK |
| LRCK | 35 | WSEL |
| SDO | 40 | DIN |

### Gain and signal level

Set the gain to 12 dB **before** connecting the speakers.

## Power

```mermaid
flowchart TB
    usb["USB-C 5 V"] --> board["Board"]
    usb --> amp["Amplifier"]
```
