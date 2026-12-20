"""Validate the local GYG responses against the pinned supplier contract."""
import json
from pathlib import Path
import sys
from jsonschema import Draft7Validator, FormatChecker

spec = json.loads((Path(__file__).resolve().parents[1] / 'tools/gyg/openapi/supplier.json').read_text())
# OpenAPI 3.0 nullable is not understood by JSON Schema draft 7.
def normalize_nullable(node):
    if isinstance(node, dict):
        if node.get("nullable") is True and isinstance(node.get("type"), str):
            node["type"] = [node["type"], "null"]
        for child in node.values():
            normalize_nullable(child)
    elif isinstance(node, list):
        for child in node:
            normalize_nullable(child)


normalize_nullable(spec["components"]["schemas"])
# EmptySuccessResponse lacks required data, so it also accepts every error.
# Enforce the documented success envelope for this local validator only.
spec["components"]["schemas"]["EmptySuccessResponse"]["required"] = ["data"]
cases = {'get-availabilities': 'Availability', 'reserve': 'Reservation',
         'cancel-reservation': 'ReservationCancellation','book':'Booking','cancel-booking':'BookingCancellation'}
selected = list(cases)[1:] if '--cart' in sys.argv else ['get-availabilities']
if "--modes" in sys.argv:
    selected = ["get-availabilities", "reserve", "book", "cancel-booking"]
rows = {op: [] for op in selected}
for line in sys.stdin:
    value = json.loads(line)
    if "--modes" in sys.argv and len(value) == 3:
        continue
    op, body = value if isinstance(value, list) else ('get-availabilities', value)
    rows[op].append(body)

for op, bodies in rows.items():
    method = 'get' if op == 'get-availabilities' else 'post'
    response = spec['paths'][f'/1/{op}/'][method]['responses']['200']['content']['application/json']
    schema = dict(response['schema'], components=spec['components'])
    validator = Draft7Validator(schema, format_checker=FormatChecker())
    for name, example in response['examples'].items():
        if '$ref' in example:
            example = spec['components']['examples'][example['$ref'].split('/')[-1]]
        if op in ('reserve','book') and name == 'Group Size Constraint':
            # Official example matches both participant and group schemas.
            # Report it separately. Keep strict oneOf for all actual responses.
            group = dict(schema, oneOf=[{'$ref': '#/components/schemas/ErrorGroupSizeConstraint'}])
            Draft7Validator(group).validate(example['value'])
            print('NOTE group fixture checked against its group branch only (ambiguous official oneOf)')
        else:
            validator.validate(example['value'])
    for body in bodies:
        validator.validate(body)
    error = spec['components']['schemas']['ErrorResponse' + cases[op]]
    expected = set(error['properties']['errorCode']['enum']) | {None}
    if op in ('reserve','book'):
        expected.add('INVALID_PARTICIPANTS_CONFIGURATION')
    if "--modes" in sys.argv:
        expected = {None}
        if op == "reserve" and "--group" in sys.argv:
            expected.add("INVALID_PARTICIPANTS_CONFIGURATION")
    if {body.get('errorCode') for body in bodies} != expected:
        raise SystemExit(f'{op}: missing success or error cases')
    print(f'OK {op}: {len(bodies)} responses and {len(response["examples"])} official examples')
