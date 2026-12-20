---
title: Markdown features
status: sample
---

# Markdown features

![Front of the speaker](images/speaker.svg)

The [drawing](images/speaker.svg) is to scale.[^scale]

> [!NOTE]
> Useful to know.

> [!TIP]
> Easier this way.

> [!IMPORTANT]
> Do not skip this.

> [!WARNING] Hot iron
> Let it cool first.

> [!CAUTION]
> This breaks things.

## Code

```bash
# Install <b>it</b>
export TARGET="/opt"
sudo apt install -y "$TARGET"
```

```yaml
name: boombox # the speaker
volume: 11
```

```json
{"name": "boombox", "loud": true}
```

```php
$speaker = new Speaker('boombox');
```

```typoscript
page = PAGE
page.10.value = Hello
```

```html
<a href="/">Home</a>
```

```unknown
left as it is
```

[^scale]: One to ten.
