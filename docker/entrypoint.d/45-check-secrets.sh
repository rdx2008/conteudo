#!/bin/sh
# Roda antes das automações do Laravel (50-laravel-automations.sh).
# Se faltar alguma variável obrigatória, o container não sobe e o log do
# Coolify mostra quais faltam. Os valores nunca são exibidos.
set -e

php /var/www/html/artisan platform:check-secrets
