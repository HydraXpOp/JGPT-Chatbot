# JGPT — AI Chatbot

A modern, responsive AI chatbot built with **PHP**, **MySQL**, **JavaScript**, and **Cloudflare Workers AI**.

JGPT is a web-based AI assistant featuring a Sakura × Aqua interface, real-time streaming responses, user authentication, conversation management, and configurable usage limits.

Designed for local development and deployment on shared hosting environments such as cPanel.

---

## Overview

JGPT provides a personal AI chat experience with independent user accounts and conversation histories.

The application uses Cloudflare Workers AI to generate AI responses, while PHP handles authentication, database operations, API requests, usage management, and conversation processing.

Its lightweight architecture makes it suitable for shared hosting environments without requiring a dedicated application server.

## Features

- **AI Integration:** Powered by Cloudflare Workers AI.
- **GLM-4.7 Flash:** Uses `@cf/zai-org/glm-4.7-flash` as the default AI model.
- **Streaming Responses:** Receives AI responses progressively using Server-Sent Events (SSE).
- **Modern Interface:** Sakura × Aqua visual design.
- **Dark & Light Themes:** Theme switching with persistent preferences.
- **Responsive Layout:** Designed for desktop, tablet, and mobile devices.
- **User Authentication:** Account registration, login, and logout.
- **Conversation Management:** Create, load, and delete conversations.
- **User Data Isolation:** Conversations and messages are associated with their respective user accounts.
- **Markdown Rendering:** Supports formatted text, lists, and code blocks.
- **Usage Management:** Configurable daily and per-minute request limits.
- **Rate Limiting:** Helps prevent excessive requests and authentication abuse.
- **Secure Configuration:** Supports keeping production credentials outside the public web directory.
- **Shared Hosting Compatibility:** Designed for PHP-based hosting environments, including cPanel.

---

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP 8.1+ | Backend and server-side logic |
| MySQL / MariaDB | Database management |
| JavaScript | Client-side functionality |
| HTML5 | Application structure |
| CSS3 | Styling and responsive interface |
| Cloudflare Workers AI | AI response generation |
| cURL | HTTP communication with Cloudflare |
| MySQLi / mysqlnd | Database connectivity |
| Apache / cPanel | Web hosting environment |
| phpMyAdmin | Database administration |

---

## Project Architecture

JGPT follows a client-server architecture.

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
          +----------+----------+
          |                     |
          v                     v
       MySQL              Cloudflare API
          |                     |
          v                     v
   User Data & Chats          AI Model
          |                     |
          +----------+----------+
                     |
                     v
              STREAMING RESPONSE
                     |
                     v
                USER INTERFACE
```

### Main Components

- **Frontend:** Handles the chat interface, themes, conversation navigation, and user interactions.
- **Backend:** Processes authentication, chat requests, API communication, and usage limits.
- **Database:** Stores user accounts, conversations, messages, and usage information.
- **AI Provider:** Generates responses through Cloudflare Workers AI.
- **Streaming Layer:** Delivers generated responses progressively to the browser.

---

## Project Structure

The application files are located directly in the repository root.

```text
JGPT-Chatbot/
│
├── api/
│   ├── bootstrap.php
│   ├── chat.php
│   ├── conversations.php
│   ├── models.php
│   └── usage.php
│
├── assets/
│   ├── css/
│   │   └── app.css
│   │
│   └── js/
│       ├── app.js
│       └── theme.js
│
├── database/
│   └── schema.sql
│
├── tools/
│   ├── diagnostics.php
│   └── test_cloudflare.php
│
├── auth.php
├── config.example.php
├── favicon.ico
├── index.php
├── logout.php
│
├── AUDIT_NOTES.md
├── REDESIGN_NOTES_FA.md
└── README.md
```

---

## Requirements

Before installing JGPT, make sure your hosting environment meets the following requirements.

### Server Requirements

- PHP 8.1 or higher.
- MySQL or MariaDB.
- PHP `mysqli` extension.
- PHP `mysqlnd` driver.
- PHP `curl` extension.
- HTTPS support for production deployment.
- Apache-compatible hosting or an appropriately configured alternative web server.

**Important:** JGPT uses MySQLi functionality that requires the `mysqlnd` driver, including `mysqli_stmt::get_result()`.

### Cloudflare Requirements

You need a Cloudflare account with:

- Cloudflare Account ID.
- An API Token with the permissions required to access Workers AI.
- Access to the selected AI model.

Default model:

```text
@cf/zai-org/glm-4.7-flash
```

---

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/HydraXpOp/JGPT-Chatbot.git
```

Navigate to the repository directory:

```bash
cd JGPT-Chatbot
```

**Important:** The application is located directly in the repository root. There is no additional `JGPT/` directory to enter.

### 2. Create a Database

Create a new MySQL database using phpMyAdmin or your hosting control panel.

Import the following file into the newly created database:

```text
database/schema.sql
```

The database schema contains the tables required by the application.

**Important:** If you already have a database containing user accounts or conversations, do not import the schema again without checking the existing tables and creating a backup.

### 3. Configure the Application

Copy:

```text
config.example.php
```

Create a configuration file named:

```text
config.php
```

The configuration file contains database credentials, Cloudflare credentials, application secrets, and other settings.

Configure the following values:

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

For longer AI responses, review the `max_completion_tokens` setting in `config.php`. The bundled example configuration currently uses a lower output limit of 450 tokens, which can be increased according to your requirements and available Cloudflare allocation.

For security, never upload your real `config.php` to GitHub.

---

## Local Development (XAMPP)

For local development:

1. Install XAMPP.
2. Start Apache and MySQL.
3. Clone or copy the repository into the `htdocs` directory.
4. Create a local MySQL database.
5. Import `database/schema.sql` using phpMyAdmin.
6. Create and configure your local `config.php`.
7. Make sure the required PHP extensions are enabled.
8. Open the application in your browser.

Example directory:

```text
C:/xampp/htdocs/JGPT-Chatbot/
```

Example URL:

```text
http://localhost/JGPT-Chatbot/
```

For local development, `config.php` can be placed in the application root, provided the application is configured to load it from that location.

---

## Deployment on cPanel

JGPT is designed to support shared hosting environments.

### 1. Upload Application Files

Upload the contents of the repository root to your desired web directory.

Example:

```text
public_html/JGPT/
```

The resulting structure should look like this:

```text
public_html/
│
└── JGPT/
    ├── api/
    ├── assets/
    ├── database/
    ├── tools/
    ├── auth.php
    ├── config.example.php
    ├── index.php
    └── logout.php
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
5. Save the full database name and username, including their cPanel prefixes.

### 3. Import the Database Schema

Open phpMyAdmin, select the newly created database, and import:

```text
database/schema.sql
```

Make sure the schema is imported into the correct database.

### 4. Configure Private Credentials

For production deployment, store `config.php` outside `public_html`.

Recommended directory structure:

```text
/home/CPANEL_USERNAME/
│
├── public_html/
│   └── JGPT/
│
└── jgpt-private/
    └── config.php
```

The application configuration loader must be able to locate the private configuration file at this location.

Update the database credentials and Cloudflare settings inside `config.php`.

Do not upload real credentials to the public repository.

### 5. Enable HTTPS

Install a valid SSL certificate for your domain.

After confirming that HTTPS works correctly, enable:

```php
'force_https' => true,
```

### 6. Verify the Installation

Check that:

- The application can connect to MySQL.
- All required database tables exist.
- Registration and login work.
- Cloudflare Workers AI responds successfully.
- Conversations can be created, loaded, and deleted.
- AI responses stream correctly.
- The application works over HTTPS.

---

## Database Structure

JGPT uses MySQL to store authentication, conversations, messages, and usage information.

The main database tables include:

| Table | Description |
|---|---|
| `users` | User account information |
| `conversations` | User conversations |
| `messages` | Conversation messages |
| `daily_usage` | Daily user usage tracking |
| `auth_attempts` | Authentication attempt tracking |
| `service_request_log` | Service request logging |
| `service_usage` | Shared service usage information |

The complete database schema is available in:

```text
database/schema.sql
```

---

## Security

Security is an important part of JGPT's architecture and deployment.

The application includes several security-related mechanisms, such as:

- Password hashing and verification.
- Prepared SQL statements.
- CSRF token validation.
- Session ID regeneration after successful authentication.
- HTTP-only session cookies.
- User-specific conversation access checks.
- Request and authentication rate limiting.
- Server-side configuration for sensitive credentials.
- Error handling that avoids exposing internal PHP errors to visitors.

### Security Recommendations

For production deployment:

- Never commit real API tokens or database passwords.
- Store production configuration outside the public web directory.
- Use HTTPS.
- Use strong, unique credentials.
- Keep PHP error details out of public responses.
- Restrict access to diagnostic utilities.
- Back up the database before applying schema changes.
- Keep PHP and server components updated.
- Review user permissions and conversation ownership checks.
- Use appropriate input validation and output escaping.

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
*.sql.gz
```

Keep `config.example.php` and the clean database schema available for installation.

---

## Diagnostics

JGPT includes command-line diagnostic utilities to help identify server and configuration problems.

The diagnostic scripts are located in:

```text
tools/
```

They are intended to be executed through PHP CLI, not opened directly in a browser.

### System Diagnostics

Run:

```bash
php tools/diagnostics.php
```

This utility checks important server requirements and application dependencies, including PHP, database connectivity, required extensions, and database tables.

### Cloudflare Connectivity Test

Run:

```bash
php tools/test_cloudflare.php
```

This utility helps verify communication with Cloudflare Workers AI.

**Note:** PHP CLI must be available to execute these commands. On shared hosting, this may require cPanel Terminal or SSH access.

---

## Troubleshooting

### Database Connection Errors

If JGPT cannot connect to MySQL:

- Verify the database name.
- Verify the full MySQL username.
- Check the database password.
- Make sure the MySQL user is assigned to the database.
- Verify the required database privileges.
- Check whether `mysqli` and `mysqlnd` are enabled.
- Confirm that the application is loading the correct `config.php`.

### Authentication Errors

If registration or login fails:

- Check the database connection.
- Verify that the required tables exist.
- Review the PHP error log.
- Check the structure of the `users` table.
- Make sure the application is using the correct configuration file.

### Cloudflare API Errors

If AI responses are not generated:

- Verify the Cloudflare Account ID.
- Check API Token permissions.
- Verify the selected model identifier.
- Make sure PHP cURL is enabled.
- Check outbound HTTPS connectivity from the hosting server.
- Run the Cloudflare diagnostic utility if PHP CLI is available.
- Review server logs without exposing sensitive credentials.

### Missing Database Tables

If registration or conversation management fails:

- Open phpMyAdmin.
- Select the correct database.
- Verify that all required tables exist.
- Check whether the application is using the expected database configuration.

### Incomplete AI Responses

If responses stop unexpectedly:

- Review the `max_completion_tokens` setting.
- Check the provider's response and error information.
- Verify the configured API timeout.
- Check hosting execution limits.
- Review streaming-related server and proxy behavior.

---

## Development Notes

Additional project documentation:

| File | Description |
|---|---|
| `AUDIT_NOTES.md` | Technical audit notes |
| `REDESIGN_NOTES_FA.md` | UI/UX redesign documentation |

For development, test changes locally before deploying them to production.

---

## Roadmap

Potential future improvements:

- [ ] Additional AI model support.
- [ ] Enhanced conversation search.
- [ ] Advanced user settings.
- [ ] Improved error reporting and monitoring.
- [ ] More robust administration tools.
- [ ] Expanded automated testing.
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
