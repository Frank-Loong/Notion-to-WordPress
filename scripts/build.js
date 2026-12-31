#!/usr/bin/env node
/** Build a reproducible WordPress plugin ZIP archive under build/. */
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const archiver = require('archiver');

const projectRoot = path.resolve(__dirname, '..');
const buildDir = path.join(projectRoot, 'build');
const pluginName = 'notion-to-wordpress';
const requiredFiles = ['notion-to-wordpress.php', 'readme.txt', 'uninstall.php'];
const requiredDirs = ['admin', 'assets', 'includes', 'languages'];

function getPluginVersion() {
  const main = fs.readFileSync(path.join(projectRoot, 'notion-to-wordpress.php'), 'utf8');
  const match = main.match(/\* Version:\s+([0-9]+\.[0-9]+\.[0-9]+(?:-[a-zA-Z0-9.-]+)?)/);
  return match ? match[1] : '1.0.0';
}

function collectEntries() {
  const entries = [];
  for (const file of requiredFiles) {
    const abs = path.join(projectRoot, file);
    if (fs.existsSync(abs)) {
      entries.push({ abs, rel: file });
    }
  }
  for (const dir of requiredDirs) {
    const absDir = path.join(projectRoot, dir);
    if (!fs.existsSync(absDir)) continue;
    for (const file of fs.readdirSync(absDir, { recursive: true, withFileTypes: true })) {
      const abs = path.join(file.parentPath, file.name);
      const rel = path.relative(projectRoot, abs).replace(/\\/g, '/');
      if (file.isFile() && !/(^|\/)\./.test(rel)) entries.push({ abs, rel });
    }
  }
  entries.sort((a, b) => a.rel.localeCompare(b.rel, 'en'));
  return entries;
}

async function build() {
  fs.rmSync(buildDir, { recursive: true, force: true });
  fs.mkdirSync(buildDir, { recursive: true });

  const version = getPluginVersion();
  const zipFileName = `${pluginName}-${version}.zip`;
  const zipPath = path.join(buildDir, zipFileName);
  const archiveDate = new Date('1980-01-01T00:00:00.000Z');
  const entries = collectEntries();

  await new Promise((resolve, reject) => {
    const output = fs.createWriteStream(zipPath);
    const archive = archiver('zip', { zlib: { level: 9 } });
    output.on('close', resolve);
    archive.on('error', reject);
    archive.pipe(output);

    for (const entry of entries) {
      archive.append(fs.readFileSync(entry.abs), {
        name: `${pluginName}/${entry.rel}`,
        date: archiveDate,
        mode: 0o100644,
      });
    }
    archive.finalize();
  });

  const buf = fs.readFileSync(zipPath);
  const sha256 = crypto.createHash('sha256').update(buf).digest('hex');
  const md5 = crypto.createHash('md5').update(buf).digest('hex');
  fs.writeFileSync(path.join(buildDir, 'checksums.txt'), `${sha256}  ${zipFileName}\n${md5}  ${zipFileName}\n`, 'utf8');
  console.log(`Built ${zipFileName} (${entries.length} files, ${(buf.length / 1024 / 1024).toFixed(2)} MB)`);
  return zipPath;
}

class WordPressBuildTool {
  build() {
    return build();
  }
}

if (require.main === module) {
  build().catch(err => {
    console.error(`Build failed: ${err.message}`);
    process.exit(1);
  });
}

module.exports = WordPressBuildTool;
module.exports.build = build;
