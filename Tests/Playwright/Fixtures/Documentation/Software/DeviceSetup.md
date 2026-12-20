# Device setup

## Install the package

```bash
sudo bash boombox-setup.sh ./boombox_1.0.0_all.deb
```

## Options

The amplifier's shutdown pin, in a line long enough to scroll sideways:

```bash
sudo env BOOMBOX_AMP_GPIO=gpiochip3/line4 BOOMBOX_HOSTNAME=boombox-kitchen BOOMBOX_LOCALE=en_GB.UTF-8 /var/www/boombox/current/deploy/device/install.sh --reconfigure
```

## First boot

1. Join the speaker's own Wi-Fi.
2. Log in.
3. Pick your home Wi-Fi.
