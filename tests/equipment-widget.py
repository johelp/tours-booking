# Run from the repository root with Playwright and Chromium. Responses are local fixtures.
import os
from pathlib import Path
output = Path(os.environ['TF_SCREENSHOTS']) if os.getenv('TF_SCREENSHOTS') else None
from playwright.sync_api import sync_playwright
with sync_playwright() as pw:
 b=pw.chromium.launch(executable_path=os.getenv('CHROMIUM','/usr/bin/chromium'))
 for w in [320,390,768,1024,1280]:
  p=b.new_page(viewport=dict(width=w,height=880))
  p.add_init_script("window.amirBooking={currency:'EUR'}")
  p.set_default_timeout(2200)
  p.on("pageerror",lambda e: print(e))
  def route(r):
   u=r.request.url
   if 'availability/day' in u:
    r.fulfill(json=[dict(id=1,time_start='07:00',time_end='10:00',available=True,slots_remaining=8,rates=[dict(person_type='adult',price_mxn=40)],equipment=[dict(id='double',name='Kayak doble',seats=2,free=4),dict(id='single',name='Kayak individual',seats=1,free=2)])])
   elif '/tours/' in u:
    r.fulfill(json=dict(id=1,name='Kayak al amanecer',fixed_date='2028-07-07',price_model='per_person',max_capacity=10,schedules=[dict(id=1)],prices=[dict(person_type='adult',price_mxn=30)],allow_children=False,allow_babies=False))
   elif 'quote' in u:r.fulfill(json=dict(total_mxn=200,breakdown=[]))
   elif u=='https://example.invalid/':r.fulfill(content_type='text/html',body='<html><head><style>'+Path('assets/css/booking-widget.css').read_text()+'</style></head><body><div data-amir-booking data-tour-id="1"></div><script type="module" src="/widget.js"></script></body></html>')
   elif u.endswith('/widget.js'):r.fulfill(content_type='application/javascript',body=Path('assets/js/booking-widget.js').read_text())
   else:r.abort()
  p.route('**/*',route)
  p.goto('https://example.invalid/')
  p.wait_for_timeout(450)
  for _ in range(4):p.locator('.ab-counter-btn').nth(1).click()
  assert p.locator('.ab-btn-primary').is_disabled()
  p.locator('fieldset input').nth(0).fill('2')
  assert p.locator('.ab-btn-primary').is_disabled()
  p.locator('fieldset input').nth(1).fill('1')
  assert p.locator('.ab-btn-primary').is_enabled()
  assert '40,00' in p.inner_text('body') and '€' in p.inner_text('body')
  assert '5 plazas para 5 personas' in p.inner_text('output')
  assert p.evaluate("document.documentElement.scrollWidth")==w
  print(w,p.inner_text('output'))
  if w in [390,768] and output: p.screenshot(path=str(output/f'Widget26-{w}.png'))
  p.locator('.ab-btn-primary').click()
  p.close()
 b.close()
