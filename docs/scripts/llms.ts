// Builds llms.txt from the docs tree so it never drifts from the published pages.
// Run by `bun run build`; writes static/llms.txt before Docusaurus copies static/.
import {readdirSync, readFileSync, writeFileSync, statSync, existsSync} from 'node:fs';
import {join, relative} from 'node:path';

const ROOT = 'docs';
const BASE = 'https://solidinvoice.co/docs/';

const fm = (src: string, key: string) =>
  src.match(new RegExp(`^${key}:\\s*(.*)$`, 'm'))?.[1].trim().replace(/^["']|["']$/g, '');

type Page = {pos: number; line: string};
type Section = {pos: number; label: string; pages: Page[]};

function url(file: string, src: string): string {
  const slug = fm(src, 'slug');
  if (slug) return BASE + slug.replace(/^\//, '') + '/';
  const path = relative(ROOT, file).replace(/\.mdx?$/, '').replace(/(^|\/)index$/, '');
  return BASE + (path ? path + '/' : '');
}

function walk(dir: string, section: Section, sections: Section[], indexPos = -1) {
  for (const name of readdirSync(dir).sort()) {
    const full = join(dir, name);
    if (statSync(full).isDirectory()) {
      const cat = join(full, '_category_.json');
      const meta = existsSync(cat) ? JSON.parse(readFileSync(cat, 'utf8')) : {};
      // Nested folders (e.g. distribution-package) stay in their parent's section.
      if (dir === ROOT) {
        const label = (meta.label ?? name).replace(/^[^\p{L}]+/u, '');
        const s: Section = {pos: meta.position ?? 99, label, pages: []};
        sections.push(s);
        walk(full, s, sections);
      } else {
        walk(full, section, sections, meta.position ?? 99);
      }
    } else if (/\.mdx?$/.test(name)) {
      const src = readFileSync(full, 'utf8');
      const title = fm(src, 'title');
      if (!title) continue;
      section.pages.push({
        pos: name.startsWith('index.') ? indexPos : Number(fm(src, 'sidebar_position') ?? 99),
        line: `- [${title}](${url(full, src)}): ${fm(src, 'description') ?? ''}`,
      });
    }
  }
}

const top: Section = {pos: 0, label: 'Getting Started', pages: []};
const sections: Section[] = [top];
walk(ROOT, top, sections);

const body = sections
  .filter((s) => s.pages.length)
  .sort((a, b) => a.pos - b.pos)
  .map((s) => `## ${s.label}\n\n` + s.pages.sort((a, b) => a.pos - b.pos).map((p) => p.line).join('\n'))
  .join('\n\n');

const out = `# SolidInvoice Documentation

> SolidInvoice is open-source invoicing software for freelancers and small businesses. Built on Symfony and PHP 8.4. Self-hostable with full data ownership, or available as a hosted SaaS with a Free plan and paid plans from $9/month (Solo $9, Pro $19, Business $39; see https://solidinvoice.co/pricing). Features include quotes, invoices (recurring and one-off), client management, online payments (Stripe, PayPal), multi-currency, taxes and discounts, a REST and GraphQL API, and an MCP server for AI agents.

${body}

## External Resources

- [Hosted SolidInvoice](https://solidinvoice.co): Sign up for the hosted version, no server needed.
- [REST API Reference](https://solidinvoice.app/api/docs): Auto-generated OpenAPI reference for the SolidInvoice REST API.
- [GitHub Repository](https://github.com/SolidInvoice/SolidInvoice): Source code, issues, releases.
- [Contribution Guide](https://github.com/SolidInvoice/SolidInvoice/blob/3.2.x/CONTRIBUTING.md): How to contribute to SolidInvoice.
`;

writeFileSync(process.argv[2] ?? 'static/llms.txt', out);
