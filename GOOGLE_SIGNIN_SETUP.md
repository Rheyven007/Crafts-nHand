Google sign-in setup

1. Run composer install --no-dev to install the Google API PHP client.
2. Set CNH_GOOGLE_CLIENT_ID to a Google OAuth web client ID (or google_client_id in app/config.local.php).
3. Add the site origin to the client's Authorized JavaScript origins in Google Cloud Console.
4. Apply database/migrations/007_account_google.sql through scripts/setup.php on deployment.

Existing password accounts must continue using their password; Google sign-in never silently links accounts by email. Google customers can use the existing password reset flow to establish a password. Tokens are verified server-side using Google's PHP library.

Local setup encountered an existing 006_commerce.sql migration bookkeeping mismatch (is_guest already exists). The new 007 account fields were applied separately without altering existing commerce data.
