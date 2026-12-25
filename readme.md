# JGPT — AI Chatbot

A modern, responsive AI chatbot powered by **PHP**, **MySQL**, and **Cloudflare Workers AI**.

JGPT is a web-based AI assistant featuring a modern Sakura × Aqua interface, conversation management, user authentication, Markdown rendering, and configurable usage limits. It is designed to run on both local development environments and shared hosting platforms such as cPanel.

---

## Overview

JGPT provides a personal AI chat experience with user-specific conversations and server-side AI processing.

The application communicates with Cloudflare Workers AI to generate responses, while PHP handles authentication, database operations, conversation management, and API requests.

The project is built with a lightweight architecture to support shared hosting environments without requiring a dedicated server.

## Features

- **AI Integration:** Powered by Cloudflare Workers AI.
- **GLM-4.7 Flash:** Uses `@cf/zai-org/glm-4.7-flash` as the default AI model.
- **Modern UI/UX:** Sakura × Aqua design with a clean and responsive interface.
- **Dark & Light Themes:** Theme switching with persistent preferences.
- **Responsive Design:** Compatible with desktop, tablet, and mobile devices.
- **User Authentication:** Account registration, login, and logout.
- **Conversation Management:** Create, load, and delete conversations.
- **User Data Isolation:** Conversations are associated with their respective user accounts.
- **Markdown Rendering:** Supports formatted text, lists, and code blocks in AI responses.
- **Usage Management:** Configurable daily and per-minute request limits.
- **Rate Limiting:** Helps prevent excessive requests and authentication abuse.
- **Private Configuration:** Keeps database credentials and API tokens outside the public web directory.
- **Shared Hosting Compatibility:** Designed for deployment on Apache-based hosting and cPanel.

---

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP 8+ | Backend and server-side logic |
| MySQL / MariaDB | Database management |
| JavaScript | Client-side functionality |
| HTML5 | Application structure |
| CSS3 | Styling and responsive interface |
| Bootstrap | UI components and layout |
| Cloudflare Workers AI | AI response generation |
| cURL | HTTP communication with Cloudflare |
| Apache | Web server |
| phpMyAdmin | Database administration |

---

## Project Architecture

JGPT follows a simple client-server architecture.

```text
                  USER
                   |
                   v
             WEB INTERFACE
             HTML / CSS / JS
                   |
                   v
              PHP BACKEND
                   |
          +--------+--------+
          |                 |
          v                 v
       MySQL          Cloudflare API
          |                 |
          v                 v
   User Data & Chats     AI Model
          |                 |
          +--------+--------+
                   |
                   v
             AI RESPONSE
                   |
                   v
              USER INTERFACE
```

### Main Components

- **Frontend:** Handles the chat interface, themes, conversation navigation, and user interactions.
- **Backend:** Processes authentication, chat requests, usage limits, and database operations.
- **Database:** Stores user accounts, conversations, messages, and usage information.
- **AI Provider:** Generates responses through Cloudflare Workers AI.

---

## Project Structure

The repository contains the application inside the `JGPT/` directory.

```text
JGPT-Chatbot/
│
├── README.md
│
└── JGPT/
    │
    ├── api/
    │   └── Backend API endpoints
    │
    ├── assets/
    │   ├── css/
    │   │   └── app.css
    │   │
    │   ├── js/
    │   │   ├── app.js
    │   │   └── theme.js
    │   │
    │   ├── favicon.png
    │   └── favicon.ico
    │
    ├── database/
    │   └── schema.sql
    │
    ├── tools/
    │   └── Diagnostic utilities
    │
    ├── auth.php
    ├── config.example.php
    ├── index.php
    ├── logout.php
    │
    ├── AUDIT_NOTES.md
    └── REDESIGN_NOTES_FA.md
```

*Note: The actual application files and available endpoints may evolve as the project develops.*

---

## Requirements

Before installing JGPT, make sure your environment supports the following:

### Server Requirements

- PHP 8.0 or higher (PHP 8.1+ recommended).
- MySQL or MariaDB.
- Apache web server with `.htaccess` support.
- PHP `mysqli` extension.
- PHP `curl` extension.
- HTTPS support for production deployment.

### Cloudflare Requirements

You need a Cloudflare account with:

- Cloudflare Account ID.
- An API Token with the permissions required to access Workers AI.

The selected AI model must also be available to your Cloudflare account.

---

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/HydraXpOp/JGPT-Chatbot.git
```

Navigate to the application directory:

```bash
cd JGPT-Chatbot/JGPT
```

### 2. Create a Database

Create a new MySQL database using phpMyAdmin or your hosting control panel.

Import the following file into the newly created database:

```text
database/schema.sql
```

The database schema provides the tables required by the application.

**Important:** If you already have a database containing user accounts and conversations, do not import the schema again without checking the existing tables and taking a backup.

### 3. Configure the Application

Copy:

```text
config.example.php
```

Create a private configuration file named:

```text
config.php
```

Configure the following settings:

| Configuration | Description |
|---|---|
| `db_host` | MySQL server hostname |
| `db_port` | MySQL server port |
| `db_name` | Database name |
| `db_user` | MySQL username |
| `db_pass` | MySQL password |
| `cloudflare_account_id` | Cloudflare Account ID |
| `cloudflare_api_token` | Cloudflare API Token |
| `cloudflare_model` | AI model identifier |
| `app_secret` | Application-specific secret |
| `force_https` | Enable HTTPS enforcement |
| `timezone` | Application timezone |

Additional configuration options control request limits, conversation history, API timeouts, and response generation.

### 4. Local Development (XAMPP)

For local development:

1. Install and start Apache and MySQL through XAMPP.
2. Place the application directory inside `htdocs`.
3. Import `database/schema.sql` into your local database.
4. Configure your local `config.php`.
5. Make sure the required PHP extensions are enabled.
6. Open the application in your browser.

Example:

```text
http://localhost/JGPT/
```

For local development, the configuration file can be placed in the application directory, provided the application is configured to load it from that location.

---

## Deployment on cPanel

JGPT is designed to support shared hosting environments.

### 1. Upload Application Files

Upload the contents of the `JGPT/` directory to your desired web directory.

Example:

```text
public_html/JGPT/
```

### 2. Create a MySQL Database

In cPanel, navigate to:

```text
Databases → MySQL Databases
```

Then:

1. Create a database.
2. Create a MySQL user.
3. Assign the user to the database.
4. Grant the required privileges.
5. Save the full database name and username, including any cPanel prefixes.

### 3. Import the Database Schema

Open phpMyAdmin, select the newly created database, and import:

```text
database/schema.sql
```

### 4. Configure Private Credentials

For better security, place the production configuration file outside `public_html`.

Recommended structure:

```text
/home/CPANEL_USERNAME/
│
├── public_html/
│   └── JGPT/
│
└── jgpt-private/
    └── config.php
```

Make sure the application's configuration loader is set up to read the private file from this location.

Configure the actual cPanel database credentials in `config.php`.

### 5. Enable HTTPS

Install a valid SSL certificate for your domain.

After verifying HTTPS, enable:

```php
'force_https' => true,
```

### 6. Verify the Installation

Check that:

- The application can connect to MySQL.
- All required database tables exist.
- Registration and login work.
- Cloudflare Workers AI responds successfully.
- Conversations can be created and loaded.
- The application works over HTTPS.

---

## Database Structure

The application uses MySQL to store authentication, conversations, messages, and usage information.

The main database tables include:

| Table | Description |
|---|---|
| `users` | User account information |
| `conversations` | User conversations |
| `messages` | Conversation messages |
| `daily_usage` | Daily usage tracking |
| `auth_attempts` | Authentication attempt tracking |
| `service_request_log` | Request logging |
| `service_usage` | Service usage information |

The database schema is available in:

```text
database/schema.sql
```

---

## Security

Security is an important part of JGPT's deployment and configuration.

Recommended security practices:

- Never commit real API tokens or database passwords.
- Store production configuration files outside the public web directory.
- Use HTTPS in production.
- Use strong, unique credentials.
- Keep PHP error details away from public visitors.
- Restrict access to diagnostic utilities.
- Back up the database before applying schema changes.
- Keep PHP and server components updated.
- Ensure users can only access their own conversations.
- Use appropriate input validation and database query protections.

### Sensitive Files

The following files and information must not be publicly exposed:

```text
config.php
Database credentials
Cloudflare API Tokens
Application secrets
Production database backups
User information
Private log files
```

A `.gitignore` file should exclude private configuration and sensitive runtime files.

Example:

```gitignore
/config.php
/jgpt-private/
/.env
*.log
*.bak
*.dump
```

Keep `config.example.php` and the clean database schema available for installation.

---

## Troubleshooting

### Database Connection Errors

If JGPT cannot connect to MySQL:

- Verify the database name.
- Verify the full MySQL username.
- Check the database password.
- Make sure the MySQL user is assigned to the database.
- Verify that the user has the required privileges.
- Check whether the `mysqli` extension is enabled.

### Cloudflare API Errors

If AI responses are not generated:

- Verify the Cloudflare Account ID.
- Check the API Token permissions.
- Verify the selected model identifier.
- Make sure PHP cURL is enabled.
- Check outbound HTTPS connectivity from the hosting server.
- Review the PHP error log without exposing sensitive credentials.

### Missing Database Tables

If registration or conversation management fails:

- Open phpMyAdmin.
- Select the correct database.
- Verify that all required tables exist.
- Check whether the application is using the correct database configuration.

### Incomplete AI Responses

If responses stop unexpectedly:

- Review the configured completion token limit.
- Check the provider's response and error information.
- Verify the configured API timeout.
- Check the hosting server's execution limits.

---

## Development Notes

The project includes additional documentation:

| File | Description |
|---|---|
| `AUDIT_NOTES.md` | Technical audit notes |
| `REDESIGN_NOTES_FA.md` | UI/UX redesign documentation |

For development, test changes locally before deploying them to production.

---

## Roadmap

Potential future improvements:

- [ ] Improved AI response streaming.
- [ ] Additional AI model support.
- [ ] Enhanced conversation search.
- [ ] Advanced user settings.
- [ ] Improved error reporting.
- [ ] More robust administration and monitoring tools.
- [ ] Additional security and performance improvements.

---

## License

No open-source license has been specified yet.

Until a license is added to the repository, all rights remain with the copyright holder. Please contact the project owner before redistributing or reusing the source code.

---

## Author

**HydraXpOp**

GitHub: [@HydraXpOp](https://github.com/HydraXpOp)

Project Repository: [JGPT-Chatbot](https://github.com/HydraXpOp/JGPT-Chatbot)

---

<p align="center">
  <strong>JGPT</strong>
  <br>
  A personal AI assistant built with modern web technologies.
</p>