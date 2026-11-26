const fs = require('node:fs');
const path = require('node:path');
const init = require('pathkit-wasm/bin/pathkit.js');
const { DOMParser } = require('@xmldom/xmldom');
function geometry(node) {
  const a = name => Number(node.getAttribute(name) || 0);
  switch (node.tagName) {
    case 'path': return node.getAttribute('d');
    case 'line': return `M${a('x1')} ${a('y1')}L${a('x2')} ${a('y2')}`;
    case 'polyline': case 'polygon': return `M${node.getAttribute('points')}${node.tagName === 'polygon' ? 'Z' : ''}`;
    case 'circle': case 'ellipse': {
      const x=a('cx'), y=a('cy'), rx=node.tagName==='circle'?a('r'):a('rx'), ry=node.tagName==='circle'?a('r'):a('ry');
      return `M${x-rx} ${y}a${rx} ${ry} 0 1 0 ${2*rx} 0a${rx} ${ry} 0 1 0 ${-2*rx} 0Z`;
    }
    case 'rect': {
      const x=a('x'),y=a('y'),w=a('width'),h=a('height');
      const rx=Math.min(a('rx')||a('ry'),w/2),ry=Math.min(a('ry')||a('rx'),h/2);
      if (!rx || !ry) return `M${x} ${y}h${w}v${h}h${-w}Z`;
      return `M${x+rx} ${y}H${x+w-rx}A${rx} ${ry} 0 0 1 ${x+w} ${y+ry}V${y+h-ry}A${rx} ${ry} 0 0 1 ${x+w-rx} ${y+h}H${x+rx}A${rx} ${ry} 0 0 1 ${x} ${y+h-ry}V${y+ry}A${rx} ${ry} 0 0 1 ${x+rx} ${y}Z`;
    }
    default: throw new Error(`Unsupported SVG element: ${node.tagName}`);
  }
}
(async () => {
  const kit = await init({wasmBinary: fs.readFileSync(require.resolve('pathkit-wasm/bin/pathkit.wasm'))});
  const root=path.dirname(require.resolve('lucide-static/package.json'));
  const version=JSON.parse(fs.readFileSync(path.join(root,'package.json'))).version;
  const names=fs.readdirSync(path.join(root,'icons')).filter(f=>f.endsWith('.svg')).sort();
  fs.mkdirSync('assets/icons',{recursive:true});
  for (const file of fs.readdirSync('assets/icons')) fs.unlinkSync(path.join('assets/icons',file));
  const entries=[];
  for (const file of names) {
    const svg=new DOMParser().parseFromString(fs.readFileSync(path.join(root,'icons',file),'utf8'),'image/svg+xml').documentElement;
    const paths=[];
    for (const node of Array.from(svg.childNodes).filter(n=>n.nodeType===1)) {
      if (node.hasAttribute('transform')) throw new Error(`Unexpected transform in ${file}`);
      const p=kit.FromSVGString(require('svgpath')(geometry(node)).unarc().abs().toString());
      if (!p || !p.stroke({width:2,join:kit.StrokeJoin.ROUND,cap:kit.StrokeCap.ROUND,miter_limit:4})) throw new Error(`Conversion failed: ${file}`);
      paths.push(`<path fill="currentColor" d="${p.toSVGString()}"/>`);
      p.delete();
    }
    if (!paths.length) throw new Error(`Empty icon: ${file}`);
    fs.writeFileSync(path.join('assets/icons',file),`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">${paths.join('')}</svg>\n`);
    const name=file.slice(0,-4);
    entries.push(`\t'${name}' => '${name.split('-').map(s=>s[0].toUpperCase()+s.slice(1)).join(' ')}',`);
  }
  fs.writeFileSync('assets/manifest.php',`<?php\n// Generated from lucide-static ${version}.\nreturn array(\n${entries.join('\n')}\n);\n`);
  fs.writeFileSync('assets/library.json',JSON.stringify({package:'lucide-static',version,count:names.length,strokeWidth:2},null,2)+'\n');
  const license=fs.readdirSync(root).find(f=>/^license/i.test(f));
  if (!license) throw new Error('Lucide license missing');
  fs.copyFileSync(path.join(root,license),'licenses/Lucide-LICENSE');
  console.log(`Built ${names.length} icons from Lucide ${version}`);
})().catch(e=>{console.error(e);process.exit(1)});
