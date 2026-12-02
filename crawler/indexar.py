#!/usr/bin/env python3
"""Carga JSON de crawling en Apache Solr con actualizaciones por lotes."""
import argparse
import json
from pathlib import Path
import requests

ALLOWED = {'id','url','titulo','contenido','categoria','dominio','profundidad','pagerank','fecha'}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--input', default='crawler/documentos_web.json')
    parser.add_argument('--solr', default='http://localhost:8983/solr/proyecto')
    parser.add_argument('--batch-size', type=int, default=50)
    args = parser.parse_args()
    if args.batch_size < 1:
        parser.error('batch-size debe ser >= 1')
    docs = json.loads(Path(args.input).read_text(encoding='utf-8'))
    if not isinstance(docs, list) or any(not isinstance(d, dict) for d in docs):
        parser.error('Se requiere un JSON que contenga una lista de documentos')
    if not docs:
        parser.error('El corpus está vacío')
    session = requests.Session()
    for offset in range(0, len(docs), args.batch_size):
        group = []
        for doc in docs[offset:offset+args.batch_size]:
            clean = {key: value for key, value in doc.items() if key in ALLOWED}
            clean['id'] = clean.get('url') or clean.get('id')
            if not clean['id']:
                parser.error('Documento sin URL/id')
            group.append(clean)
        r = session.post(args.solr.rstrip('/') + '/update', params={'commit':'false', 'wt':'json'},
                         json=group, timeout=45)
        r.raise_for_status()
        if r.json().get('responseHeader',{}).get('status') != 0:
            raise RuntimeError(f'Solr no confirmó lote {offset}')
        print(f'Indexados {min(offset+len(group),len(docs))}/{len(docs)}')
    resp = session.post(args.solr.rstrip('/')+'/update', json={'commit':{}}, timeout=45)
    resp.raise_for_status()
    q = session.get(args.solr.rstrip('/')+'/select', params={'q':'*:*','rows':0,'wt':'json'},timeout=15)
    q.raise_for_status()
    print('Total de documentos en core:', q.json()['response']['numFound'])


if __name__=='__main__':
    main()
