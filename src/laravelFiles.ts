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
  ],
  { query: '?raw', import: 'default', eager: true }
) as Record<string, string>;

function detectLanguage(path: string): string {
  if (path.endsWith('.blade.php')) return 'Blade';
  if (path.endsWith('.php')) return 'PHP';
  if (path.endsWith('.json')) return 'JSON';
  if (path.endsWith('.md')) return 'Markdown';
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
 * Generates a self-extracting bash script that recreates the full /laravel-hrms directory
 * on any Linux/macOS/WSL machine with PHP 8.2+ and MySQL.
 */
export function downloadLaravelProjectBundle(): void {
  const lines: string[] = [
    '#!/usr/bin/env bash',
    'set -euo pipefail',
    'TARGET_DIR="meridian-hrms-laravel"',
    'mkdir -p "$TARGET_DIR"',
    'cd "$TARGET_DIR"',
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

  lines.push('echo "Meridian HRMS Laravel files extracted into $(pwd)."');
  lines.push('echo "Next steps: composer install && cp .env.example .env && php artisan key:generate && php artisan serve"');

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
