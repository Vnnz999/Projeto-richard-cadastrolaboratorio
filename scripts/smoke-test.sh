#!/usr/bin/env bash
#
# Verificação de fumaça sem criar ou alterar dados.
# Uso: ./scripts/smoke-test.sh
# Variáveis opcionais: API_URL (padrão http://localhost:8081),
#                      FRONTEND_URL (padrão http://localhost:8080)

set -euo pipefail

API_URL="${API_URL:-http://localhost:8081}"
FRONTEND_URL="${FRONTEND_URL:-http://localhost:8080}"
falhas=0

verificar_status() {
  local descricao="$1" esperado="$2" obtido="$3"
  if [ "$obtido" = "$esperado" ]; then
    printf '  [OK]   %s (HTTP %s)\n' "$descricao" "$obtido"
  else
    printf '  [FALHA] %s: esperado HTTP %s, obtido %s\n' "$descricao" "$esperado" "$obtido"
    falhas=$((falhas + 1))
  fi
}

status_http() {
  curl -s -o /dev/null -w '%{http_code}' "$@"
}

echo "== 1. Saúde da API e interface =="
verificar_status 'GET /health' '200' "$(status_http "$API_URL/health")"
verificar_status 'GET / (frontend)' '200' "$(status_http "$FRONTEND_URL/")"

echo "== 2. Acesso direto, sem login =="
verificar_status 'GET /dashboard' '200' "$(status_http "$API_URL/dashboard")"
verificar_status 'GET /laboratorios' '200' "$(status_http "$API_URL/laboratorios")"
verificar_status 'POST /auth/login removido' '404' "$(status_http -X POST "$API_URL/auth/login")"

echo "== 3. CORS para a interface =="
preflight=$(curl -s -o /dev/null -D - -X OPTIONS "$API_URL/laboratorios" \
  -H 'Origin: http://localhost:8080' \
  -H 'Access-Control-Request-Method: POST' \
  -H 'Access-Control-Request-Headers: content-type' | tr -d '\r')
status=$(printf '%s\n' "$preflight" | head -n 1 | awk '{print $2}')
verificar_status 'OPTIONS /laboratorios' '204' "$status"
if printf '%s\n' "$preflight" | grep -qi '^access-control-allow-headers:.*content-type'; then
  echo '  [OK]   CORS permite JSON'
else
  echo '  [FALHA] CORS não permite Content-Type'
  falhas=$((falhas + 1))
fi

echo "== 4. Gerenciamento exige corpo JSON =="
verificar_status 'POST /laboratorios sem Content-Type' '415' \
  "$(status_http -X POST "$API_URL/laboratorios" -d '{}')"

if [ "$falhas" -gt 0 ]; then
  echo
  echo "Resultado: $falhas verificação(ões) com falha."
  exit 1
fi

echo
echo "Resultado: todas as verificações passaram."
