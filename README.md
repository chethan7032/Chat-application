<div align="center">

# 💬 ChatApp — Real-Time Messenger

**A modern, full-featured real-time chat application built with Laravel 12 & WebSockets**

[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3.x-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white)](https://tailwindcss.com)
[![License](https://img.shields.io/badge/License-MIT-green?style=for-the-badge)](LICENSE)

</div>

---

## ✨ Features

| Feature | Description |
|---|---|
| ⚡ **Real-Time Messaging** | Instant message delivery powered by Laravel Reverb (WebSockets) |
| ⌨️ **Typing Indicators** | Live animated dots when the other person is typing |
| 👁️ **Read Receipts** | Double-check marks when messages are seen |
| 🟢 **Online Status** | See who's online or offline in real time |
| ⭐ **Favorites** | Pin your most important conversations for quick access |
| 💾 **Saved Messages** | Save messages privately to yourself |
| 📎 **File & Image Sharing** | Send images (PNG, JPG, GIF) and files (ZIP, RAR, TXT) |
| 🎨 **Custom Messenger Colors** | Personalize your chat color theme |
| 🌙 **Dark Mode** | Full dark mode support |
| 🔒 **Authentication** | Secure login & registration via Laravel Breeze |
| 🔍 **User Search** | Search contacts by name or message history |
| 🗑️ **Delete Messages** | Delete individual messages or full conversations |

---

## 🛠️ Tech Stack

### Backend
- **[Laravel 12](https://laravel.com)** — PHP framework
- **[Laravel Reverb](https://reverb.laravel.com)** — First-party WebSocket server
- **[Chatify](https://github.com/munafio/chatify)** — Chat messenger package
- **[Laravel Sanctum](https://laravel.com/docs/sanctum)** — API authentication
- **[Laravel Breeze](https://laravel.com/docs/starter-kits)** — Authentication scaffolding
- **[Pusher PHP Server](https://github.com/pusher/pusher-http-php)** — Broadcasting driver

### Frontend
- **[Tailwind CSS](https://tailwindcss.com)** — Utility-first CSS framework
- **[Alpine.js](https://alpinejs.dev)** — Lightweight JS framework
- **[Vite](https://vitejs.dev)** — Frontend build tool
- **jQuery + Pusher JS** — Real-time event handling

### Database
- **SQLite** (default) — Zero-config local database

---

## 🚀 Getting Started

### Prerequisites

- PHP >= 8.2
- Composer
- Node.js >= 16
- Git

### Installation

**1. Clone the repository**
```bash
git clone https://github.com/chethan7032/Chat-application.git
cd Chat-application
```

**2. Install PHP dependencies**
```bash
composer install
```

**3. Install Node dependencies**
```bash
npm install
```

**4. Set up environment file**
```bash
cp .env.example .env
php artisan key:generate
```

**5. Configure your `.env` file**
```env
DB_CONNECTION=sqlite

BROADCAST_CONNECTION=reverb

REVERB_APP_ID=your_app_id
REVERB_APP_KEY=your_app_key
REVERB_APP_SECRET=your_app_secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

PUSHER_APP_ID=your_app_id
PUSHER_APP_KEY=your_app_key
PUSHER_APP_SECRET=your_app_secret
PUSHER_APP_CLUSTER=mt1
PUSHER_HOST=127.0.0.1
PUSHER_PORT=8080
PUSHER_SCHEME=http
```

**6. Create the SQLite database**
```bash
touch database/database.sqlite
```

**7. Run migrations and seed the database**
```bash
php artisan migrate:fresh --seed
```

**8. Build frontend assets**
```bash
npm run build
```

---

## ▶️ Running the Application

You need **3 terminals** running simultaneously:

**Terminal 1 — Laravel server**
```bash
php artisan serve
```

**Terminal 2 — Reverb WebSocket server**
```bash
php artisan reverb:start --debug
```

**Terminal 3 — Vite (for development)**
```bash
npm run dev
```

Then open your browser at: **[http://127.0.0.1:8000](http://127.0.0.1:8000)**

---

## 👥 Demo Users

After seeding, 103 users are available. Use any of these to log in:

| Name | Email | Password |
|---|---|---|
| Alice Johnson | alice@example.com | password123 |
| Bob Smith | bob@example.com | password123 |
| Charlie Brown | charlie@example.com | password123 |
| *(100 more fake users)* | see database | password123 |

---

## 📁 Project Structure

```
Chat-application/
├── app/
│   ├── Http/Controllers/     # Request handlers
│   ├── Models/               # Eloquent models (User, ChMessage, ChFavorite...)
│   └── Services/             # ChatPolicyService
├── config/
│   └── chatify.php           # Messenger configuration
├── database/
│   ├── migrations/           # Database schema
│   └── seeders/              # DatabaseSeeder (103 users)
├── public/
│   └── js/chatify/           # Chat frontend logic
├── resources/
│   ├── js/                   # Alpine.js + Axios bootstrap
│   ├── css/                  # Tailwind styles
│   └── views/vendor/Chatify/ # Messenger blade templates
└── routes/
    ├── web.php
    ├── channels.php          # Broadcasting channel auth
    └── chatify/              # Chatify package routes
```

---

## ⚙️ Configuration

### Chatify Settings (`config/chatify.php`)
| Option | Default | Description |
|---|---|---|
| `storage_disk_name` | `public` | Disk for uploaded files |
| `user_avatar.default` | `avatar.png` | Default user avatar |
| `attachments.max_upload_size` | `150 MB` | Max file upload size |
| `gravatar.enabled` | `true` | Use Gravatar for avatars |

---

## 🔧 Common Issues

**`ViteManifestNotFoundException`**
```bash
npm run build
```

**`Pusher key null` error**
> Make sure `PUSHER_APP_KEY` values are set in your `.env` file.

**`No internet access` in messenger**
> Ensure your Reverb WebSocket server is running: `php artisan reverb:start`

**SQLite database missing**
```bash
touch database/database.sqlite
php artisan migrate
```

---

## 🤝 Contributing

Contributions are welcome! Feel free to:
1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

---

## 📄 License

This project is open-source and available under the [MIT License](LICENSE).

---

<div align="center">

**Built with ❤️ using Laravel**

⭐ **Star this repo if you found it helpful!** ⭐

[![GitHub](https://img.shields.io/badge/GitHub-chethan7032-181717?style=for-the-badge&logo=github)](https://github.com/chethan7032/Chat-application)

</div>
