const fs = require('fs');
const parser = require('php-parser');
const code = fs.readFileSync('../tools/mock-ozon.php', 'utf8');
const engine = new parser.Engine({
  parser: { extractDoc: false, suppressErrors: false, version: '8.1' },
  ast: { withPositions: true },
});
try {
  const ast = engine.parseCode(code, 'mock-ozon.php');
  const children = ast.children || [];
  const fns = children.filter((n) => n.kind === 'function');
  const classes = children.filter((n) => n.kind === 'class');
  console.log('PARSE OK');
  console.log('top-level nodes:', children.length);
  console.log('functions:', fns.map((f) => f.name && f.name.name).join(','));
  console.log('classes:', classes.map((c) => c.name).join(','));
  const methods = classes.flatMap((c) => (c.body || []).filter((m) => m.kind === 'method').map((m) => c.name + '::' + m.name.name));
  console.log('methods:', methods.join(','));
  if (!code.trimEnd().endsWith('}')) console.log('WARN: no closing brace at end');
} catch (e) {
  console.log('PARSE ERROR');
  console.log(String(e && e.message));
  if (e && e.lineNumber) console.log('line', e.lineNumber, 'col', e.columnNumber);
}
