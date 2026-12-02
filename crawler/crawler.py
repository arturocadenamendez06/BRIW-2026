#!/usr/bin/env python3
"""Crawler respetuoso BFS para documentos HTML públicos en español."""
from __future__ import annotations
import argparse
from collections import deque
from datetime import datetime, timezone
import json
import logging
from pathlib import Path
import re
import time
from urllib.parse import urljoin, urlparse, urlunparse, urldefrag
from urllib.robotparser import RobotFileParser
import requests
from bs4 import BeautifulSoup

LOGGER = logging.getLogger('crawler')
UA = 'BRIW-2026-academic-crawler/1.0 (+contactar al administrador del sitio para exclusión)'
MAX_BYTES = 2_000_000


def normalize(url: str) -> str | None:
    try:
        url, _ = urldefrag(url)
        p = urlparse(url)
        if p.scheme.lower() not in ('http', 'https') or not p.hostname:
            return None
        host = p.hostname.lower()
        if p.port and p.port not in (80, 443):
            host += f':{p.port}'
        path = re.sub(r'/+', '/', p.path or '/')
        if path != '/':
            path = path.rstrip('/')
        return urlunparse((p.scheme.lower(), host, path, '', p.query, ''))
    except (ValueError, TypeError):
        return None


def category(url: str) -> str:
    parts = [s for s in urlparse(url).path.split('/') if s]
    return parts[0].lower() if parts else 'general'


def extract(html: str, url: str, depth: int) -> tuple[dict | None, list[str]]:
    soup = BeautifulSoup(html, 'html.parser')
    links = [urljoin(url, a.get('href', '')) for a in soup.find_all('a', href=True)]
    for tag in soup(['script', 'style', 'nav', 'footer', 'header', 'aside', 'noscript', 'form', 'svg']):
        tag.decompose()
    title = soup.title.get_text(' ', strip=True) if soup.title else ''
    h1 = soup.find('h1')
    if not title and h1:
        title = h1.get_text(' ', strip=True)
    main = soup.find('main') or soup.find('article') or soup.body or soup
    content = re.sub(r'\s+', ' ', main.get_text(' ', strip=True)).strip()
    if len(content) < 100:
        return None, links
    p = urlparse(url)
    doc = {'id': url, 'url': url, 'titulo': (title or url)[:500],
           'contenido': content[:200000], 'categoria': category(url),
           'dominio': p.hostname, 'profundidad': depth}
    return doc, links


class Robots:
    def __init__(self, session: requests.Session, agent: str):
        self.session, self.agent = session, agent
        self.cache = {}

    def allowed(self, url: str) -> tuple[bool, float]:
        p = urlparse(url)
        root = f'{p.scheme}://{p.netloc}'
        if root not in self.cache:
            robot_url = root + '/robots.txt'
            parser = RobotFileParser()
            try:
                r = self.session.get(robot_url, timeout=8)
                if r.status_code in (401, 403):
                    self.cache[root] = (None, False)
                elif r.status_code >= 500:
                    self.cache[root] = (None, False)
                elif r.ok:
                    parser.parse(r.text.splitlines())
                    self.cache[root] = (parser, True)
                else:
                    self.cache[root] = (None, True)
            except requests.RequestException:
                LOGGER.warning('robots.txt inaccesible, se omite dominio %s', root)
                self.cache[root] = (None, False)
        parser, granted = self.cache[root]
        if not granted:
            return False, 0
        return (parser.can_fetch(self.agent, url), parser.crawl_delay(self.agent) or 0) if parser else (True, 0)


def crawl(seeds: list[str], *, limit: int, depth_limit: int, delay: float, same_host: bool) -> list[dict]:
    queue = deque()
    allowed_hosts = set()
    for seed in seeds:
        url = normalize(seed)
        if url:
            queue.append((url, 0))
            allowed_hosts.add(urlparse(url).hostname)
    if not queue:
        raise ValueError('No hay URLs semilla válidas')
    session = requests.Session()
    session.headers.update({'User-Agent': UA, 'Accept-Language': 'es,es-MX;q=0.9'})
    robots = Robots(session, UA)
    visited = set()
    docs = []
    last_access: dict[str, float] = {}
    while queue and len(docs) < limit:
        url, depth = queue.popleft()
        if url in visited or depth > depth_limit:
            continue
        visited.add(url)
        host = urlparse(url).hostname
        if same_host and host not in allowed_hosts:
            continue
        permitted, crawl_delay = robots.allowed(url)
        if not permitted:
            LOGGER.info('Omitida por robots.txt: %s', url)
            continue
        required_delay = max(delay, crawl_delay)
        wait = required_delay - (time.monotonic() - last_access.get(host, -1e9))
        if wait > 0:
            time.sleep(wait)
        try:
            with session.get(url, timeout=(5, 15), allow_redirects=True, stream=True) as response:
                last_access[host] = time.monotonic()
                response.raise_for_status()
                final_url = normalize(response.url)
                if not final_url or (same_host and urlparse(final_url).hostname not in allowed_hosts):
                    continue
                if 'text/html' not in response.headers.get('Content-Type', '').lower():
                    continue
                data = bytearray()
                for chunk in response.iter_content(chunk_size=65536):
                    data.extend(chunk)
                    if len(data) > MAX_BYTES:
                        raise ValueError('HTML demasiado grande')
                response.encoding = response.encoding or response.apparent_encoding
                html = bytes(data).decode(response.encoding or 'utf-8', errors='replace')
            doc, links = extract(html, final_url, depth)
            if doc:
                docs.append(doc)
                LOGGER.info('[%d/%d] %s', len(docs), limit, final_url)
            if depth < depth_limit:
                for link in links:
                    n = normalize(link)
                    if n and n not in visited and (not same_host or urlparse(n).hostname in allowed_hosts):
                        if not re.search(r'\.(pdf|zip|png|jpg|jpeg|gif|svg|docx?|xlsx?|pptx?)(\?|$)', n, re.I):
                            queue.append((n, depth + 1))
        except (requests.RequestException, ValueError, UnicodeError) as exc:
            LOGGER.warning('No se pudo procesar %s: %s', url, exc)
    LOGGER.info('Completado: documentos=%d, URLs visitadas=%d', len(docs), len(visited))
    return docs


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--seeds', default='crawler/seeds.txt')
    ap.add_argument('--output', default='crawler/documentos_web.json')
    ap.add_argument('--max-pages', type=int, default=200)
    ap.add_argument('--max-depth', type=int, default=4)
    ap.add_argument('--delay', type=float, default=1.0)
    ap.add_argument('--allow-external', action='store_true')
    args = ap.parse_args()
    if args.max_pages < 1 or args.max_depth < 0 or args.delay < 0:
        ap.error('max-pages debe ser positivo; depth y delay no pueden ser negativos')
    log_path = Path('crawler/crawl.log')
    log_path.parent.mkdir(parents=True, exist_ok=True)
    logging.basicConfig(level=logging.INFO, format='%(asctime)s %(levelname)s %(message)s',
                        handlers=[logging.StreamHandler(), logging.FileHandler(log_path, encoding='utf-8')])
    seeds = [line.strip() for line in Path(args.seeds).read_text(encoding='utf-8').splitlines()
             if line.strip() and not line.lstrip().startswith('#')]
    docs = crawl(seeds, limit=args.max_pages, depth_limit=args.max_depth,
                 delay=args.delay, same_host=not args.allow_external)
    target = Path(args.output)
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(json.dumps(docs, ensure_ascii=False, indent=2), encoding='utf-8')
    print(f'Guardados {len(docs)} documentos en {target}')


if __name__ == '__main__':
    main()
