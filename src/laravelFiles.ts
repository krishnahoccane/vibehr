export interface LaravelSourceFile {
  path: string;
  folder: string;
  name: string;
  content: string;
  language: string;
}

const rawModules = import.meta.glob(
  [
    '/laravel-hrms/**/*.php',
    '/laravel-hrms/**/*.json',
    '/laravel-hrms/**/*.md',
    '/laravel-hrms/.env.example',
    '/laravel-hrms/.gitignore',
    '/laravel-hrms/.htaccess',
    '/laravel-hrms/public/.htaccess',
    '/laravel-hrms/artisan',
  ],
  { query: '?raw', import: 'default', eager: true }
) as Record<string, string>;

function detectLanguage(path: string): string {
  if (path.endsWith('.blade.php')) return 'Blade';
  if (path.endsWith('.php') || path === 'artisan') return 'PHP';
  if (path.endsWith('.json')) return 'JSON';
  if (path.endsWith('.md')) return 'Markdown';
  if (path.endsWith('.htaccess')) return 'Apache';
  if (path.endsWith('.gitignore')) return 'Git';
  return 'ENV';
}

export const LARAVEL_FILES: LaravelSourceFile[] = Object.entries(rawModules)
  .map(([fullPath, content]) => {
    const cleanPath = fullPath.replace(/^\/laravel-hrms\//, '');
    const parts = cleanPath.split('/');
    const name = parts[parts.length - 1];
    const folder = parts.length > 1 ? parts.slice(0, -1).join('/') : 'root';
    return {
      path: cleanPath,
      folder,
      name,
      content,
      language: detectLanguage(cleanPath),
    };
  })
  .sort((a, b) => a.path.localeCompare(b.path));

/**
 * Generates a self-extracting bash script that recreates the full Laravel HRMS directory
 * (including zero-CLI auto-env, web-bootstrapper, artisan, public/index.php, and .htaccess)
 * ready to push to Git and open directly at https://your-domain.com/install.
 */
export function downloadLaravelProjectBundle(): void {
  const lines: string[] = [
    '#!/usr/bin/env bash',
    'set -euo pipefail',
    'TARGET_DIR="${1:-.}"',
    'mkdir -p "$TARGET_DIR"',
    'cd "$TARGET_DIR"',
    '',
    '# Create required Laravel writable directories',
    'mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache',
    '',
  ];

  for (const file of LARAVEL_FILES) {
    const dir = file.path.includes('/') ? file.path.slice(0, file.path.lastIndexOf('/')) : '';
    if (dir) {
      lines.push(`mkdir -p "${dir}"`);
    }
    const delimiter = 'MERIDIAN_EOF_9921';
    lines.push(`cat <<'${delimiter}' > "${file.path}"`);
    lines.push(file.content);
    lines.push(delimiter);
    lines.push('');
  }

  lines.push('chmod +x artisan');
  lines.push('chmod -R 775 storage bootstrap/cache');
  lines.push('echo "Meridian HRMS extracted into $(pwd)."');
  lines.push('echo "No CLI commands needed — open https://your-domain.com/install in your browser to complete setup."');

  const blob = new Blob([lines.join('\n')], { type: 'text/x-shellscript;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = 'meridian-hrms-laravel-mysql.sh';
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}
