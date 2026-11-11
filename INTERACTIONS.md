The shared dropdown component in public/assets/js/interactions.js preserves native select values for forms while rendering a consistent searchable list. Product options include thumbnails. Keyboard navigation supports arrow keys, Home, End, Enter and Escape.

Delivery addresses use a local Philippines reference file. Province and city/municipality choices are dependent; Metro Manila and the BARMM Special Geographic Area have their own address groups. Postal codes require four digits. Barangay and street details remain editable text. Geographic grouping does not imply delivery coverage; the configured delivery quote still decides coverage and fees.

Reference sources:
- https://psa.gov.ph/classification/psgc
- https://psa.gov.ph/classification/psgc/municipalities
- https://psgc.cloud/api/cities-municipalities

System support is available without creating a customer account. Anonymous conversations use a private server-session key; other visitors and unrelated customers cannot read them. Only system administrators can read the global support inbox and reply as agents. Store administrators can request support for their own concerns but cannot access other users? system support chats. Product chat remains restricted to customers and store administrators.

Support starts with the FAQ assistant. Live support stays hidden until the visitor chooses Talk to a real agent; visitors can return to the assistant at any time. New live conversations require an explicit request_agent flag. The FAQ assistant uses curated keyword rules and quick questions. It routes website/account concerns to system support and product/order questions to the administrator chat. It does not require an external AI service or send questions to an external provider.

Setup: run C:/xampp/php/php.exe scripts/setup.php (or scripts/install-interactions.php for just the new system support tables). The obsolete support schema is no longer created by migration 006; migration 011 supplies the working system-support tables. Existing obsolete tables are left untouched.

Validation completed with live API tests for public support, cross-session authorization, reply retrieval, bot routing, Philippine address acceptance/rejection, and 28 role-appropriate API routes. Browser checks covered custom dropdown selection, image options, anonymous support, saved addresses, the icon send button and mobile popover bounds. Run the database-independent address validation check with C:/xampp/php/php.exe tests/philippine-addresses.php.
