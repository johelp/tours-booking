"""Validate the response body of every local availability test against the pinned GYG spec."""
import json
from pathlib import Path
import sys
from jsonschema import Draft7Validator, FormatChecker

spec = json.loads((Path(__file__).resolve().parents[1] / 'tools/gyg/openapi/supplier.json').read_text())
response = spec['paths']['/1/get-availabilities/']['get']['responses']['200']['content']['application/json']
schema = dict(response['schema'], components=spec['components'])
validator = Draft7Validator(schema, format_checker=FormatChecker())
for example in response['examples'].values():
    validator.validate(example['value'])

seen = set()
success = count = 0
for line in sys.stdin:
    body = json.loads(line)
    validator.validate(body)
    count += 1
    if 'errorCode' in body:
        seen.add(body['errorCode'])
    else:
        success += 1
errors = spec['components']['schemas']['ErrorResponseAvailability']['properties']['errorCode']['enum']
if not success or seen != set(errors):
    raise SystemExit('Missing success or error cases')
print(f'OK {count} responses and {len(response["examples"])} official examples')
