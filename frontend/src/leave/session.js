let accountId = null;
let email = null;

export function setLeaveSession(user) {
  accountId = user?.account_id ?? null;
  email = user?.email ?? null;
}

export function clearLeaveSession() {
  accountId = null;
  email = null;
}

export function leaveHeaders() {
  const headers = {};
  if (accountId != null) headers['X-Leave-Account-Id'] = String(accountId);
  if (email) headers['X-Leave-Email'] = email;
  return headers;
}
