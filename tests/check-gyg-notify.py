"""Check actual outbound bodies against the pinned GetYourGuide API."""
import json
from pathlib import Path
import sys
from jsonschema import Draft7Validator, FormatChecker

spec = json.loads((Path(__file__).resolve().parents[1] / 'tools/gyg/openapi/gyg.json').read_text())
op = spec['paths']['/1/notify-availability-update']['post']
content = op['requestBody']['content']['application/json']
schema = dict(content['schema'], components=spec['components'])
validator = Draft7Validator(schema, format_checker=FormatChecker())
for example in content['examples'].values():
    validator.validate(example['value'])

count = 0
for line in sys.stdin:
    body = json.loads(line)
    validator.validate(body)
    if set(body) != {'data'} or set(body['data']) != {'productId', 'availabilities'}:
        raise ValueError('Unexpected notification fields')
    slots = body['data']['availabilities']
    if not slots or any(set(slot) != {'dateTime', 'vacancies'} or slot['vacancies'] < 0 for slot in slots):
        raise ValueError('Expected absolute availability only')
    count += 1
if not count:
    raise ValueError('No notifications received')
print(f'OK {count} notifications and {len(content["examples"])} official requests')
