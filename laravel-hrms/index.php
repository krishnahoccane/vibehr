<?php

/**
 * Shared-hosting root fallback entrypoint (e.g. Hostinger/cPanel public_html).
 * Delegates directly to public/index.php so the app boots even if root .htaccess
 * rewrite rules are bypassed.
 */

require __DIR__.'/public/index.php';
