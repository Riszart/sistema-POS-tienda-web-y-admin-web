function resolveApiBase() {
  const envUrl = (import.meta.env.VITE_API_URL || '').trim();
  if (envUrl && !envUrl.includes('127.0.0.1') && !envUrl.includes('localhost')) {
    return envUrl.replace(/\/+$/, '');
  }
  if (typeof window !== 'undefined') {
    if (window.location.protocol === 'https:') {
      return `${window.location.origin}/api/v1`;
    }
    return `http://${window.location.hostname}:8000/api/v1`;
  }
  return 'http://127.0.0.1:8000/api/v1';
}

const API_BASE = resolveApiBase();

async function fetchWithRetry(url, init, retries = 1) {
  try {
    const res = await fetch(url, init);
    if ((res.status === 502 || res.status === 503 || res.status === 504) && retries > 0) {
      await new Promise((r) => setTimeout(r, 2500));
      return fetchWithRetry(url, init, retries - 1);
    }
    return res;
  } catch (err) {
    if (retries > 0 && (!init.method || init.method.toUpperCase() === 'GET')) {
      await new Promise((r) => setTimeout(r, 2500));
      return fetchWithRetry(url, init, retries - 1);
    }
    throw err;
  }
}

export async function apiRequest(path, options = {}) {
  const token = localStorage.getItem('z3dgina_token');
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
    ...(options.headers || {}),
  };

  const isGet = !options.method || options.method.toUpperCase() === 'GET';
  const res = await fetchWithRetry(
    `${API_BASE}${path}`,
    {
      ...options,
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
    },
    isGet ? 1 : 0
  );

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const firstValidation = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    const err = new Error(data?.error || firstValidation || data?.message || `Error HTTP ${res.status}`);
    err.status = res.status;
    err.payload = data;
    throw err;
  }
  return data;
}

export async function apiUpload(path, formData) {
  const token = localStorage.getItem('z3dgina_token');
  const headers = {
    Accept: 'application/json',
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };

  const res = await fetch(`${API_BASE}${path}`, {
    method: 'POST',
    headers,
    body: formData,
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const firstValidation = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw new Error(data?.error || firstValidation || data?.message || `Error HTTP ${res.status}`);
  }
  return data;
}
