#!/usr/bin/env node
// Read-only safeguard for destructive PHPUnit fixtures. No credentials printed.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.existsSync(path.join(root, file)) ? fs.readFileSync(path.join(root, file), 'utf8') : '';
const envValue = (text, name) => {
  const line = text.split(/\r?\n/).find(l => new RegExp('^\\s*' + name + '\\s*=').test(l));
  if (!line) return null;
  return line.slice(line.indexOf('=') + 1).trim().replace(/^['"]|['"]$/g, '');
};
const phpunitValue = (name) => {
  const xml = read('phpunit.xml').replace(/<!--[\s\S]*?-->/g, '');
  const match = xml.match(new RegExp('<server\\s+name="' + name + '"\\s+value="([^"]+)"'));
  return match ? match[1] : null;
};
const development = envValue(read('.env'), 'DB_DATABASE');
const testing = process.env.DB_DATABASE || phpunitValue('DB_DATABASE') || envValue(read('.env.testing'), 'DB_DATABASE');
const testConnection = process.env.DB_CONNECTION || phpunitValue('DB_CONNECTION') || envValue(read('.env.testing'), 'DB_CONNECTION') || envValue(read('.env'), 'DB_CONNECTION');
if (!testing) {
  console.error('BLOCK: PHPUnit has no explicitly selected DB_DATABASE in process environment, phpunit.xml or .env.testing.');
  console.error('Destructive fixtures must not inherit the application database. Provision a separate test DB before running them.');
  process.exitCode = 1;
} else if (testing === development && development && testConnection !== 'sqlite') {
  console.error('BLOCK: Test DB_DATABASE equals application DB_DATABASE. Destructive PHPUnit fixtures could erase application tables.');
  process.exitCode = 1;
} else if (testConnection === 'sqlite' && testing === ':memory:') {
  console.log('PASS: PHPUnit explicitly targets in-memory SQLite. Check suite compatibility with SQLite before running.');
} else if (!/(test|_ci|_spec)/i.test(testing)) {
  console.error('REVIEW: Test DB name is not clearly isolated (expected testing/CI designation).');
  process.exitCode = 1;
} else {
  console.log('PASS: PHPUnit declares a separate testing database name.');
  console.log('NOTE: Verify the actual PHP process environment and database server configuration; this static check is not authoritative.');
}
console.log('No database connections or destructive operations were performed.');
