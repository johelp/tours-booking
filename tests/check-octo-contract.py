"""Validate the read pilot against OCTO's pinned OpenAPI 3.1 response schemas."""
from hashlib import sha256
import json
from pathlib import Path
import sys
import yaml
from jsonschema import Draft202012Validator, FormatChecker

source = Path(sys.argv[1]).read_bytes()
if sha256(source).hexdigest() != '02a6de6abe0abe980ce1d30c25a1fefabff31063010e235e315ca6f4012b11fa':
    raise SystemExit('Unexpected OCTO specification revision')
spec = yaml.safe_load(source)
expected = {'/supplier', '/products', '/products/{id}', '/availability', '/availability/calendar'}
if '--bookings' in sys.argv:
    expected.update(['/bookings/{uuid}/extend', '/bookings', '/bookings/{uuid}', '/bookings/{uuid}/confirm', '/bookings/{uuid}/cancel'])
if '--modes' in sys.argv:
    expected = {'/products/{id}', '/availability', '/bookings', '/bookings/{uuid}/confirm', '/bookings/{uuid}/cancel'}
seen = set()
count = 0
for line in sys.stdin:
    value = json.loads(line)
    if "--modes" in sys.argv and len(value) == 2:
        continue
    route, status, body = value
    path = '/products/{id}' if route.startswith('products/') else '/' + route
    method = 'post' if path.startswith('/availability') else 'get'
    patch = route.startswith('PATCH ')
    if patch: route = route[6:]
    if route.startswith('bookings'):
        parts = route.split('/')
        if len(parts) > 1:
            parts[1] = '{uuid}'
        path = '/' + '/'.join(parts)
        method = 'patch' if patch else ('get' if len(parts) == 2 else 'post')
    op = spec['paths'][path][method]
    if path == '/products/{id}' and status == 400:
        # The product path defines only 200. This is a local error assertion.
        if body.get('error') != 'INVALID_PRODUCT_ID':
            raise SystemExit('Invalid product must not expose another product')
        continue
    schema = op['responses'][str(status)]['content']['application/json']['schema']
    Draft202012Validator(dict(schema, components=spec['components']), format_checker=FormatChecker()).validate(body)
    if status == 200:
        seen.add(path)
    count += 1
if seen != expected:
    raise SystemExit('Missing OCTO routes')
print(f'OK {count} OCTO responses across {len(seen)} routes')
