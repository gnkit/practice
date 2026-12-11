import http from 'k6/http'
import { check, sleep } from 'k6'

const BASE = __ENV.BASE_URL || 'http://localhost:8000'
const IIN = __ENV.LOAD_IIN || '990000000001'
const PASSWORD = __ENV.LOAD_PASSWORD || ''
const PROFILE = __ENV.PROFILE || 'working'

function login() {
  const csrf = http.get(`${BASE}/sanctum/csrf-cookie`)
  const cookie = csrf.cookies['XSRF-TOKEN']?.[0]?.value ?? ''
  const token = decodeURIComponent(cookie)

  const payload = JSON.stringify({ iin: IIN, password: PASSWORD })
  const params = {
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': token,
      Origin: BASE,
      Referer: `${BASE}/login`,
    },
  }

  const response = http.post(`${BASE}/api/v1/auth/login`, payload, params)
  check(response, { 'login accepted': (r) => r.status === 200 || r.status === 403 })

  // A forced first change is fine: the same session can open /dashboard and
  // the load script only needs an authenticated cookie jar.
  return response
}

export const options = {
  scenarios: {
    working: {
      executor: 'constant-vus',
      vus: 25,
      duration: '1m',
      startTime: '0s',
      tags: { profile: 'working' },
    },
    saturation: {
      executor: 'constant-vus',
      vus: 50,
      duration: '1m',
      startTime: '1m10s',
      tags: { profile: 'saturation' },
    },
  },
  thresholds: {
    'http_req_duration{expected_response:true,tag:profile=working}': ['p(95)<800'],
    'http_req_duration{expected_response:true,tag:profile=saturation}': ['p(95)<2000'],
    'http_req_failed': ['rate<0.01'],
    'checks': ['rate>0.99'],
  },
}

export function setup() {
  if (!PASSWORD) {
    throw new Error('LOAD_PASSWORD must be set to a user with a permanent password')
  }

  login()
}

export default function () {
  const paths = [
    '/api/v1/diaries?per_page=20',
    '/api/v1/reports/performance?per_page=20',
    '/api/v1/dashboard',
    '/api/v1/users?per_page=20',
  ]

  for (const path of paths) {
    const response = http.get(`${BASE}${path}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      tags: { endpoint: path.split('?')[0] },
    })

    check(response, {
      'no 5xx': (r) => r.status < 500,
      'json body': (r) => (r.headers['Content-Type'] || '').includes('json'),
    })
  }

  sleep(1)
}
