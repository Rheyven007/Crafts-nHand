Chat is available under Messages for customers and administrators. Customers can start a general conversation or use Ask about this product on a product page. Messages refresh every five seconds while the inbox is open. JPG, PNG and WebP images up to 3 MB can be attached and opened at full size. Images are stored privately in storage/chat and served only to the owning customer and administrators.

Install the chat schema on another environment with:
C:/xampp/php/php.exe scripts/install-chat.php

The migration is database/migrations/009_chat.sql. Existing support tickets remain separate. scripts/serve.ps1 configures the upload temporary directory for local PHP development.

Each customer has one conversation with the store. Products are shared as clickable message cards with an image, name and current price. The composer lets either participant share another product. Migration 010_shared_chat.sql merges older product conversations while preserving their messages and product context; scripts/install-chat.php applies both chat migrations.

Unread message and non-chat notification counts refresh every five seconds. The Messages and Notifications navigation entries display individual counts, and the account button displays their total on desktop and mobile. Reading a conversation clears its message badge.
