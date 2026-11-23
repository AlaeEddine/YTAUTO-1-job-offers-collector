'use strict';

/**
 * Crawler Playwright du « Collecteur d'offres d'emploi » (Laravel).
 *
 * Principes :
 *  - Piloté EXCLUSIVEMENT par la configuration transmise par Laravel
 *    (elle-même lue depuis la table `sources` en MySQL) : aucune liste
 *    de sites codée en dur ici.
 *  - Extraction adaptable par site via des sélecteurs CSS configurés
 *    (page de liste + page de détail + pagination).
 *  - Respect des limites d'accès : délai aléatoire entre requêtes,
 *    plafond de pages, timeout, vérification simple de robots.txt.
 *  - Aucune donnée n'est inventée : les champs introuvables restent null.
 *
 * Entrée :  node index.js --config <run.json> --out <result.json>
 * Sortie :  fichier JSON { status, message, pagesCrawled, offers[], errors[] }
 */

const fs = require('fs');
const { chromium } = require('playwright');

const USER_AGENT =
  'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) ' +
  'Chrome/131.0.0.0 Safari/537.36 JobOffersCollector/1.0 (+contact administrateur)';
const DETAIL_HARD_LIMIT = 200;
const MAX_ERRORS_KEPT = 200;

// ---------- Petits utilitaires ----------
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Délai poli : valeur configurée +/- variation aléatoire de ~30 %. */
function politeDelay(ms) {
  const jittered = Math.round(ms * (0.85 + Math.random() * 0.3));
  return sleep(Math.max(250, jittered));
}

function truncate(text, max) {
  const value = String(text == null ? '' : text);
  return value.length > max ? value.slice(0, max) + '…' : value;
}

function normalizeUrlKey(url) {
  if (!url) return null;
  try {
    const parsed = new URL(url);
    parsed.hash = '';
    return parsed.toString();
  } catch {
    return String(url);
  }
}

// ---------- Journal des erreurs ----------
class RunLogger {
  constructor() {
    this.errors = [];
  }
  add(level, message, context = {}) {
    if (this.errors.length >= MAX_ERRORS_KEPT) return;
    this.errors.push({ level, message: truncate(message, 500), context });
  }
}

// ---------- Analyse des arguments ----------
function parseArgs() {
  const args = { config: null, out: null };
  const argv = process.argv.slice(2);
  for (let i = 0; i < argv.length; i += 1) {
    if (argv[i] === '--config' && argv[i + 1]) args.config = argv[i + 1];
    else if (argv[i] === '--out' && argv[i + 1]) args.out = argv[i + 1];
  }
  return args;
}

// ---------- robots.txt : vérification simple ----------
/**
 * Vérifie que le chemin de l'URL de départ est autorisé par robots.txt
 * (règles « Disallow » du groupe * ou d'un agent dédié). Sans robots.txt,
 * l'accès est réputé autorisé. Analyse volontairement conservatrice.
 */
async function isAllowedByRobots(context, startUrl, logger) {
  let origin;
  try {
    origin = new URL(startUrl).origin;
  } catch {
    return false;
  }
  try {
    const response = await context.request.get(origin + '/robots.txt', {
      timeout: 8000,
      failOnStatusCode: false,
    });
    if (!response.ok()) return true;

    const text = await response.text();
    const userAgentToken = 'jobofferscollector';
    const disallows = [];
    let currentUserAgents = [];
    let active = false;

    for (const rawLine of text.split(/\r?\n/)) {
      const line = rawLine.replace(/#.*$/, '').trim();
      if (!line) continue;
      const [rawKey, ...rest] = line.split(':');
      const key = rawKey.trim().toLowerCase();
      const value = rest.join(':').trim().toLowerCase();
      if (key === 'user-agent') {
        currentUserAgents = value ? [value] : [];
        active = currentUserAgents.some((agent) => agent === '*' || agent.includes(userAgentToken));
      } else if (key === 'disallow' && active) {
        disallows.push(value);
      }
    }

    const path = new URL(startUrl).pathname || '/';
    for (const rule of disallows) {
      if (rule === '' ) continue; // « Disallow: » vide = tout autorisé.
      if (rule === '/') {
        logger.add('error', `robots.txt interdit le crawl de ${origin} (Disallow: /).`, { origin });
        return false;
      }
      if (path.startsWith(rule)) {
        logger.add('error', `robots.txt interdit le chemin ${path} (Disallow: ${rule}).`, { path });
        return false;
      }
    }
    return true;
  } catch {
    // robots.txt inaccessible : on ne bloque pas la collecte pour autant.
    return true;
  }
}

// ---------- Extraction dans le navigateur ----------
/**
 * Extrait les champs décrits par les sélecteurs, à l'intérieur d'un périmètre
 * (élément de liste pour la page de résultats, document entier pour le détail).
 * La fonction est évaluée dans la page ; les regex de nettoyage sont
 * appliquées côté Node ensuite.
 */
async function extractFromPage(page, scopeSelector, fieldSpecs) {
  return page.evaluate(
    ({ scopeSelector, fieldSpecs }) => {
      const extractValue = (scope, spec) => {
        // Label-driven fields: some boards expose key/value rows whose class
        // names are shared, so the label ("Contrat", "Lieu de travail") is the
        // only stable anchor. The first matching row wins.
        if (spec.rows) {
          const rows = Array.from(scope.querySelectorAll(spec.rows));
          for (const row of rows) {
            const labelEl = spec.labelSelector ? row.querySelector(spec.labelSelector) : row;
            const label = labelEl ? String(labelEl.textContent).replace(/\s+/g, ' ').trim() : '';
            if (spec.labelRegex) {
              try {
                if (!new RegExp(spec.labelRegex, 'i').test(label)) continue;
              } catch {
                continue;
              }
            }
            const valueEl = !spec.valueSelector
              ? row
              : (spec.valueSelector === ':scope' ? row : row.querySelector(spec.valueSelector));
            if (!valueEl) continue;
            const value = String(valueEl.textContent).replace(/[ \t]+/g, ' ').trim();
            if (value) return value;
          }
          return null;
        }

        const selectors = [spec.selector].concat(spec.fallback || []).filter(Boolean);
        for (const selector of selectors) {
          let nodes = [];
          if (selector === ':scope' || selector === ':self') {
            nodes = [scope];
          } else if (spec.multiple) nodes = Array.from(scope.querySelectorAll(selector));
          else {
            const node = scope.querySelector(selector);
            nodes = node ? [node] : [];
          }
          if (nodes.length === 0) continue;

          const readNode = (node) => {
            let value = null;
            if (!spec.attr || spec.attr === 'text') value = node.textContent;
            else if (spec.attr === 'html') value = node.innerHTML;
            else value = node.getAttribute(spec.attr);
            if (value == null) return null;
            // On normalise les espaces horizontaux sans écraser les retours à la ligne
            // (utile pour les descriptions multi-paragraphes).
            value = String(value).replace(/[ \t]+/g, ' ').trim();
            if (value === '') return null;
            // URLs absolues pour href/src/action.
            if (['href', 'src', 'action'].includes(spec.attr)) {
              try {
                value = new URL(value, document.baseURI).toString();
              } catch {
                return null;
              }
            }
            return value;
          };

          const values = nodes.map(readNode).filter((v) => v != null);
          if (values.length === 0) continue;
          return spec.multiple ? values.join(', ') : values[0];
        }
        return null;
      };

      const scopes = scopeSelector === 'document'
        ? [document.body]
        : Array.from(document.querySelectorAll(scopeSelector));
      const results = [];
      for (const scope of scopes) {
        const row = {};
        for (const [key, spec] of Object.entries(fieldSpecs)) {
          if (!spec || (typeof spec.selector !== 'string' && !spec.rows)) continue;
          row[key] = extractValue(scope, spec);
        }
        results.push(row);
      }
      return results;
    },
    { scopeSelector, fieldSpecs }
  );
}

/** Applique les regex de nettoyage configurées et nettoie les valeurs. */
function applyRegex(value, spec) {
  if (value == null) return null;
  let result = String(value).trim();
  if (result === '') return null;
  if (spec.regex) {
    try {
      const match = new RegExp(spec.regex).exec(result);
      if (!match) return null;
      result = (match[1] !== undefined ? match[1] : match[0]).trim();
      if (result === '') return null;
    } catch {
      // Regex invalide : on garde la valeur brute.
    }
  }
  if (spec.collapseWhitespace) result = result.replace(/\s+/g, ' ').trim();
  return result;
}

// ---------- Navigation ----------
async function gotoUrl(page, url, cfg, logger) {
  try {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: cfg.timeoutMs });
    try {
      await page.waitForSelector(cfg.selectors.list.container, { timeout: 8000 });
    } catch {
      // Conteneur absent : la page sera considérée vide (fin de pagination).
    }
    await sleep(500); // Léger temps de rendu pour les sites à scripts.
    return true;
  } catch (error) {
    logger.add('error', `Page inaccessible : ${url} — ${truncate(error.message, 200)}`, { url });
    return false;
  }
}

/** Trouve l'URL de la page suivante (méthode « next_link »). */
async function findNextPageUrl(page, nextSelector) {
  try {
    const url = await page.evaluate((selector) => {
      const link = document.querySelector(selector);
      if (!link) return null;
      const href = link.getAttribute('href');
      if (!href) return null;
      try {
        return new URL(href, document.baseURI).toString();
      } catch {
        return null;
      }
    }, nextSelector);
    return url;
  } catch {
    return null;
  }
}

/** Vérifie si le bouton « load_more » est encore cliquable. */
async function clickLoadMore(page, selector) {
  try {
    const button = page.locator(selector).first();
    if (!(await button.count())) return false;
    await button.click({ timeout: 5000 });
    await sleep(1500);
    return true;
  } catch {
    return false;
  }
}

/**
 * Pagination cliquable numérotée (Livewire, SPA) : clique le lien/bouton dont
 * le texte vaut exactement le numéro de page, puis attend le rafraîchissement.
 */
async function clickPageNumber(page, selector, number) {
  try {
    const locator = page.locator(selector);
    const count = await locator.count();
    for (let i = 0; i < count; i += 1) {
      const item = locator.nth(i);
      const text = ((await item.textContent()) || '').replace(/\s+/g, ' ').trim();
      if (text !== String(number)) continue;
      await item.click({ timeout: 5000 });
      await sleep(1400);
      await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
      return true;
    }
  } catch {
    return false;
  }
  return false;
}

/** Extrait une page de résultats et renvoie les offres brutes. */
async function extractListPage(page, cfg) {
  const listSpec = cfg.selectors.list || {};
  const fieldSpecs = listSpec.fields || {};
  const rows = await extractFromPage(page, listSpec.container, fieldSpecs);
  // Nettoyage des regex configurées, champ par champ.
  return rows.map((row) => {
    const cleaned = {};
    for (const [key, value] of Object.entries(row)) {
      cleaned[key] = applyRegex(value, fieldSpecs[key] || {});
    }
    return cleaned;
  });
}

// ---------- Collecte principale ----------
async function collect(page, cfg, logger) {
  const offers = [];
  const seenUrls = new Set();
  const maxPages = Math.max(1, cfg.maxPages || 1);
  const pagination = cfg.pagination || { method: 'none' };
  const method = pagination.method || 'none';
  let pagesCrawled = 0;

  let currentUrl = cfg.startUrl;
  let continueBrowsing = true;
  let consecutiveFailures = 0;
  let pagesVisited = new Set();

  // Ces méthodes ont leur propre boucle plus bas : passer par la boucle
  // générique d'abord faisait visiter la page de départ deux fois (une
  // fois ici, une fois dans le bloc dédié) et doublait le trafic.
  const standaloneMethods = ['page_url', 'load_more', 'click_pages'];

  while (continueBrowsing && !standaloneMethods.includes(method) && pagesCrawled < maxPages) {
    if (pagesCrawled > 0) await politeDelay(cfg.delayMs);

    const pageOk = await gotoUrl(page, currentUrl, cfg, logger);
    if (!pageOk) {
      consecutiveFailures += 1;
      if (pagesCrawled === 0) {
        return { offers: [], pagesCrawled: 0, failed: true };
      }
      if (consecutiveFailures >= 3) break;
      continueBrowsing = false;
      break;
    }
    consecutiveFailures = 0;
    pagesCrawled += 1;
    pagesVisited.add(normalizeUrlKey(currentUrl));

    const rows = await extractListPage(page, cfg);
    if (rows.length === 0) {
      logger.add('warning', `Aucune offre détectée sur ${currentUrl} (sélecteur container ?).`, {
        url: currentUrl,
      });
    }

    for (const row of rows) {
      const urlKey = normalizeUrlKey(row.url);
      const dedupKey = urlKey || `title:${row.title || ''}|${row.company || ''}`;
      if (seenUrls.has(dedupKey)) continue;
      seenUrls.add(dedupKey);
      offers.push(row);
    }

    // Pagination.
    if (method === 'next_link') {
      const nextUrl = await findNextPageUrl(page, pagination.next_selector);
      if (!nextUrl || pagesVisited.has(normalizeUrlKey(nextUrl))) break;
      currentUrl = nextUrl;
    } else if (method === 'page_url') {
      // La navigation par modèle d'URL est gérée avant la boucle.
      break;
    } else if (method === 'load_more') {
      // Méthode gérée séparément après la boucle (clics sur le même document).
      break;
    } else {
      break; // 'none' : une seule page.
    }
  }

  // Méthode « page_url » : itération sur les numéros de page.
  if (method === 'page_url') {
    offers.length = 0;
    seenUrls.clear();
    const template = pagination.page_url_template || null;
    if (!template || !template.includes('{page}')) {
      logger.add('error', 'Méthode page_url : modèle d\'URL absent ou sans {page}.');
    } else {
      const startPage = Number.isFinite(pagination.start_page) ? pagination.start_page : 1;
      for (let pageNumber = startPage; pageNumber < startPage + maxPages; pageNumber += 1) {
        if (pagesCrawled > 0) await politeDelay(cfg.delayMs);
        currentUrl = template.replace('{page}', String(pageNumber));
        const pageOk = await gotoUrl(page, currentUrl, cfg, logger);
        if (!pageOk) {
          if (pageNumber === startPage) return { offers: [], pagesCrawled: 0, failed: true };
          break;
        }
        pagesCrawled += 1;
        const rows = await extractListPage(page, cfg);
        if (rows.length === 0 && pageNumber > startPage) break;
        for (const row of rows) {
          const urlKey = normalizeUrlKey(row.url);
          if (urlKey && seenUrls.has(urlKey)) continue;
          if (urlKey) seenUrls.add(urlKey);
          offers.push(row);
        }
      }
    }
  }

  // Méthode « load_more » : clics répétés sur le même document.
  if (method === 'load_more') {
    offers.length = 0;
    seenUrls.clear();
    if (await gotoUrl(page, cfg.startUrl, cfg, logger)) {
      pagesCrawled = 1;
      const collectVisible = async () => {
        const rows = await extractListPage(page, cfg);
        for (const row of rows) {
          const urlKey = normalizeUrlKey(row.url);
          const dedupKey = urlKey || `title:${row.title || ''}|${row.company || ''}`;
          if (seenUrls.has(dedupKey)) continue;
          seenUrls.add(dedupKey);
          offers.push(row);
        }
      };
      await collectVisible();
      for (let clickIndex = 1; clickIndex < maxPages; clickIndex += 1) {
        await politeDelay(cfg.delayMs);
        const clicked = await clickLoadMore(page, pagination.next_selector);
        if (!clicked) break;
        pagesCrawled += 1;
        await collectVisible();
      }
    }
  }

  // Méthode « click_pages » : pagination numérotée d'une application Livewire.
  if (method === 'click_pages') {
    offers.length = 0;
    seenUrls.clear();
    if (await gotoUrl(page, cfg.startUrl, cfg, logger)) {
      pagesCrawled = 1;
      const collectVisible = async () => {
        const rows = await extractListPage(page, cfg);
        for (const row of rows) {
          const urlKey = normalizeUrlKey(row.url);
          const dedupKey = urlKey || `title:${row.title || ''}|${row.company || ''}`;
          if (seenUrls.has(dedupKey)) continue;
          seenUrls.add(dedupKey);
          offers.push(row);
        }
      };
      await collectVisible();
      for (let pageNumber = 2; pageNumber <= maxPages; pageNumber += 1) {
        await politeDelay(cfg.delayMs);
        const clicked = await clickPageNumber(page, pagination.next_selector, pageNumber);
        if (!clicked) break;
        pagesCrawled += 1;
        await collectVisible();
      }
    }
  }

  return { offers, pagesCrawled, failed: false };
}

/** Visite la page de détail de chaque offre pour compléter les champs. */
async function enrichWithDetails(page, cfg, offers, logger) {
  const detailSpec = (cfg.selectors && cfg.selectors.detail) || null;
  const fieldSpecs = (detailSpec && detailSpec.fields) || null;
  if (!fieldSpecs) return;

  let processed = 0;
  for (const offer of offers) {
    if (!offer.url || processed >= DETAIL_HARD_LIMIT) continue;
    await politeDelay(cfg.delayMs);
    try {
      await page.goto(offer.url, { waitUntil: 'domcontentloaded', timeout: cfg.timeoutMs });
      await sleep(400);
      const [detailRow] = await extractFromPage(page, 'document', fieldSpecs);
      if (!detailRow) continue;
      for (const [key, value] of Object.entries(detailRow)) {
        const cleaned = applyRegex(value, fieldSpecs[key] || {});
        if (cleaned != null) offer[key] = cleaned;
      }
      processed += 1;
    } catch (error) {
      logger.add('warning', `Page de détail inaccessible : ${offer.url} — ${truncate(error.message, 150)}`, {
        url: offer.url,
      });
    }
  }
}

// ---------- Point d'entrée ----------
async function main() {
  const args = parseArgs();
  if (!args.config || !args.out) {
    process.stderr.write('Usage : node index.js --config <fichier> --out <fichier>\n');
    process.exit(2);
  }

  const cfg = JSON.parse(fs.readFileSync(args.config, 'utf8'));
  const logger = new RunLogger();

  const browser = await chromium.launch({
    headless: true,
    args: ['--no-sandbox', '--disable-dev-shm-usage'],
  });

  const context = await browser.newContext({
    userAgent: USER_AGENT,
    viewport: { width: 1366, height: 900 },
    locale: 'fr-FR',
    extraHTTPHeaders: { 'Accept-Language': 'fr-FR,fr;q=0.9' },
  });
  const page = await context.newPage();

  let status = 'success';
  let message = 'Collecte terminée.';
  let pagesCrawled = 0;
  let offers = [];

  try {
    if (!(await isAllowedByRobots(context, cfg.startUrl, logger))) {
      status = 'failed';
      message = 'Collecte refusée : robots.txt interdit l\'accès à cette source.';
    } else {
      const collected = await collect(page, cfg, logger);
      pagesCrawled = collected.pagesCrawled;
      offers = collected.offers;
      if (collected.failed) {
        status = 'failed';
        message = 'Page de départ inaccessible : aucune offre collectée.';
      } else {
        await enrichWithDetails(page, cfg, offers, logger);
      }
    }
  } catch (error) {
    status = 'failed';
    message = `Erreur inattendue du crawler : ${truncate(error.message, 300)}`;
  } finally {
    await context.close().catch(() => {});
    await browser.close().catch(() => {});
  }

  if (logger.errors.length > 0 && status === 'success') {
    status = 'partial';
    message = 'Collecte terminée avec des avertissements.';
  }

  const result = {
    sourceId: cfg.sourceId,
    status,
    message,
    pagesCrawled,
    offers,
    errors: logger.errors,
  };
  fs.writeFileSync(args.out, JSON.stringify(result, null, 1), 'utf8');
  process.stderr.write(`[crawler] source=${cfg.sourceId} status=${status} pages=${pagesCrawled} offres=${offers.length}\n`);
  process.exit(0);
}

main().catch(async (error) => {
  process.stderr.write(`[crawler] erreur fatale : ${error.stack || error.message}\n`);
  process.exit(1);
});
