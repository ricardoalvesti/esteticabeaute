#!/bin/sh
# Backup periódico do banco (pg_dump formato custom) e dos arquivos de exames (volume de documentos).
# Usa o dono do banco: o papel da aplicação obedece ao RLS e dumparia vazio.
# Variáveis: PGHOST PGUSER PGPASSWORD PGDATABASE, BACKUP_RETENTION_DAYS (14), BACKUP_INTERVAL_HOURS (24).
set -eu

DEST="${BACKUP_DIR:-/backups}"
RETENCAO="${BACKUP_RETENTION_DAYS:-14}"
INTERVALO="${BACKUP_INTERVAL_HOURS:-24}"

fazer_backup() {
  carimbo=$(date +%Y%m%d-%H%M%S)

  pg_dump -Fc -f "$DEST/db-$carimbo.dump.tmp"
  mv "$DEST/db-$carimbo.dump.tmp" "$DEST/db-$carimbo.dump"

  if [ -d /docs ]; then
    tar -czf "$DEST/docs-$carimbo.tgz.tmp" -C /docs .
    mv "$DEST/docs-$carimbo.tgz.tmp" "$DEST/docs-$carimbo.tgz"
  fi

  # Só apaga os antigos depois de um backup novo bem-sucedido.
  find "$DEST" -type f \( -name 'db-*.dump' -o -name 'docs-*.tgz' \) -mtime "+$RETENCAO" -delete
  date -u +%Y-%m-%dT%H:%M:%SZ > "$DEST/ULTIMO_OK"
  echo "[backup] ok $carimbo"
}

mkdir -p "$DEST"

# Execução única: `backup.sh uma-vez`
if [ "${1:-}" = "uma-vez" ]; then
  fazer_backup
  exit 0
fi

while true; do
  fazer_backup || echo "[backup] FALHOU $(date -u +%FT%TZ)" >&2
  sleep $((INTERVALO * 3600))
done
