const path = require('node:path');
const {execFileSync} = require('node:child_process');
const version = require('../package.json').version;
execFileSync('bash', ['scripts/package-release.sh', `v${version}`, path.resolve('dist')], {stdio:'inherit'});
