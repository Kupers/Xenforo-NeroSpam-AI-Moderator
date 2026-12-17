# NeroSpam AI Moderator

AI-powered content moderation add-on for XenForo 2.3+ with LLM backend support, per-group rules, per-thread AI auto-responses, and StopForumSpam integration.

**Русский**: Аддон искусственного интеллекта для модерации спама в XenForo. Проверяет посты, профили, комментарии и контактные формы через LLM (Ollama, OpenAI API, YandexGPT). Журнал с полным контекстом, действия по категориям, интеграция StopForumSpam.

## Features / Возможности

- **Multi-LLM Support**: Ollama, OpenAI-compatible APIs, YandexGPT
- **Content Types**: Posts, threads, profile posts, comments, contact forms, user account checks
- **Actions**: Reject, queue for moderation, delete with logging
- **Per-Category & Per-Group Rules**: Customize handling for spam, ads, insults, hate speech, malicious content
- **AI Auto-Replies**: Thread-level AI responses to spam with customizable triggers
- **Comprehensive Log**: Shows actual message text, IP address, user/guest name, content links
- **StopForumSpam Integration**: Auto-submit detected spam to SFS
- **Admin Control**: Easy ACP configuration, inline moderation, batch actions

## Installation / Установка

### Via ACP
1. Download `NeroSpam-1.0.29.zip` from [Releases](https://github.com/Kupers/Xenforo-NeroSpam-AI-Moderator/releases)
2. Admin CP → Add-ons → Install from Archive
3. Upload ZIP, confirm, run job
4. Configure settings in Admin CP → NeroSpam

### Via Git (Development)
```bash
cd src/addons
git clone https://github.com/Kupers/Xenforo-NeroSpam-AI-Moderator.git Kuper/NeroSpam
# Then run install via ACP or rebuild add-on metadata
```

## Configuration / Конфигурация

Admin CP → NeroSpam → Settings

- **Enabled**: Turn on/off AI moderation
- **Moderation Mode**: Pre-moderation (immediate) or post-moderation (async)
- **LLM Backend**: Choose Ollama, OpenAI, or YandexGPT
- **Spam Threshold**: Score for action (0.0–1.0)
- **Actions by Category**: Set for spam, ads, insults, hate, malicious content
- **Per-User Actions**: Custom rules for detected bad actors
- **Logging**: Enable/disable moderation log
- **Ban Rules**: Days, delete user content

## LLM Setup

### Ollama (Local)
- URL: `http://localhost:11434`
- Model: `mistral` or `neural-chat` (recommended for moderation)

### OpenAI API
- Base URL: `https://api.openai.com/v1` (or compatible)
- Model: `gpt-3.5-turbo`, `gpt-4` etc.
- API Key: Get from [platform.openai.com](https://platform.openai.com)

### YandexGPT
- API Key: [yandex.cloud](https://cloud.yandex.com)
- Folder ID: Your YandexCloud folder ID

## Moderation Log / Журнал

Navigate to Admin CP → NeroSpam → Log

Shows:
- **User/Guest**: Who posted
- **IP Address**: Original IP
- **Content**: Message snippet (first 255 chars) + link to post/profile/form
- **Action**: What was done (deleted, queued, rejected)
- **Category**: Detected category (spam, ad, insult, hate, malicious)
- **Score**: AI confidence (0–1)
- **Reason**: LLM-generated explanation

## Localization / Локализация

- **English**: Built-in
- **Русский**: Russian (included)

## Requirements

- XenForo 2.3.0+
- PHP 8.0.0+
- cURL or streams (for API calls)
- LLM API access (Ollama, OpenAI, YandexGPT, etc.)

## License

MIT License — see LICENSE file

## Support

For issues, feature requests, and discussions:
- **GitHub Issues**: [Kupers/Xenforo-NeroSpam-AI-Moderator/issues](https://github.com/Kupers/Xenforo-NeroSpam-AI-Moderator/issues)
- **GitHub Discussions**: [Kupers/Xenforo-NeroSpam-AI-Moderator/discussions](https://github.com/Kupers/Xenforo-NeroSpam-AI-Moderator/discussions)

---

Developed by **Kuper** | XenForo add-on | AI-powered moderation
