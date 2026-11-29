export class ApiError extends Error {
  constructor(message, status, fields = {}) {
    super(message);
    this.status = status;
    this.fields = fields;
  }
}

export async function request(path, { method = 'GET', body } = {}) {
  const token = localStorage.getItem('token');
  const headers = { Accept: 'application/json' };
  if (token) headers.Authorization = 'Bearer ' + token;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  let response;
  try {
    response = await fetch('/api' + path, {
      method, headers, body: body === undefined ? undefined : JSON.stringify(body)
    });
  } catch {
    throw new ApiError('Нет связи с сервером. Проверьте подключение и повторите попытку.', 0);
  }
  if (response.status === 204) return null;
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    throw new ApiError(data?.error ?? 'Сервер вернул ошибку', response.status, data?.errors);
  }
  if (data === null) throw new ApiError('Сервер прислал непонятный ответ', response.status);
  return data;
}
