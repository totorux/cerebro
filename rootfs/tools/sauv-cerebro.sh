#!/bin/bash
# Sauvegarde quotidienne de la base de Cerebro (MariaDB, conteneur séparé), lancée par cron entre 22 h et minuit.
#   - fichier : $CEREBRO_BACKUP_DIR/cerebro_AAAA-MM-JJ_HHhMM.sql.gz (défaut /var/backups/cerebro, volume
#     ${CEREBRO_DATA_DIR}/sauvegardes sur l'hôte : conservé entre deux Deploy) ;
#   - rétention : les CEREBRO_BACKUP_RETENTION dernières (3 par défaut), quel que soit CEREBRO_TOOLS_STATUS ;
#   - dump vérifié (gzip intact, « Dump completed » à la fin) avant de remplacer quoi que ce soit ;
#   - --securite : sauvegarde « avant-restauration_… » faite par restaure-cerebro.sh (3 dernières gardées).
# Le dossier public n'est plus sauvegardé ici : c'est déjà un volume sur l'hôte.
# Paramètres : /etc/cerebro/cerebro.env (généré à partir du .env Docker). Restauration : /tools/restaure-cerebro.sh
#
# EN: daily backup of the Cerebro database, run by cron between 10 pm and midnight. Kept: the last
#     CEREBRO_BACKUP_RETENTION (3 by default) in every mode. The dump is checked before anything is replaced.
#     --securite: "avant-restauration_…" backup made by restaure-cerebro.sh. Restore: /tools/restaure-cerebro.sh

[ -r /etc/cerebro/cerebro.env ] && . /etc/cerebro/cerebro.env

backup_dir="${CEREBRO_BACKUP_DIR:-/var/backups/cerebro}"
retention="${CEREBRO_BACKUP_RETENTION:-3}"
[[ "$retention" =~ ^[1-9][0-9]*$ ]] || retention=3
prefixe="cerebro"
[ "${1:-}" = "--securite" ] && prefixe="avant-restauration"
exec_date=$(date +%Y-%m-%d_%Hh%M)
log="$backup_dir/sauvegarde.log"
fichier="$backup_dir/${prefixe}_$exec_date.sql.gz"

journal() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$log"; }

mkdir -p "$backup_dir" || { echo "ERROR: cannot create $backup_dir" >&2; exit 1; }
chmod 700 "$backup_dir"

# Une seule sauvegarde à la fois / One backup at a time
exec 9>"$backup_dir/.verrou"
flock -n 9 || { journal "ERROR: another backup is running"; echo "ERROR: another backup is running" >&2; exit 1; }

journal "Backup start ($prefixe): $fichier"
# Mot de passe passé par variable d'environnement : invisible dans « ps » / Password passed as an environment variable: invisible in "ps"
umask 077
MYSQL_PWD="$CEREBRO_MYSQL_PASSWORD" mariadb-dump -h "${MARIADB_SERVER:-cerebrodb-git}" -P "${MARIADB_PORT:-3306}" \
    -u "$CEREBRO_MYSQL_LOGIN" --single-transaction --quick --routines --events --triggers \
    "$CEREBRO_MYSQL_DB" 2>> "$log" | gzip > "$fichier.tmp"
etat=("${PIPESTATUS[@]}")

if [ "${etat[0]}" -ne 0 ] || [ "${etat[1]}" -ne 0 ] || ! gzip -t "$fichier.tmp" 2>/dev/null \
    || ! zcat "$fichier.tmp" | tail -n 3 | grep -q "Dump completed"
then
    rm -f "$fichier.tmp"
    journal "ERROR: database backup failed (mariadb-dump ${etat[0]}, gzip ${etat[1]}): previous backups kept"
    echo "ERROR: database backup failed, see $log" >&2
    exit 1
fi
mv -f "$fichier.tmp" "$fichier"
journal "Backup OK: $fichier ($(du -h "$fichier" | cut -f1))"

# Rotation : les $retention dernières sauvegardes de ce type (nom daté : l'ordre alphabétique est chronologique)
# EN: rotation: the last $retention backups of this kind (dated name: alphabetical order is chronological)
ls -1 "$backup_dir"/"${prefixe}"_20??-??-??_??h??.sql.gz 2>/dev/null | sort -r | tail -n +$((retention + 1)) | while read -r ancien
do
    journal "Cleanup: $ancien"
    rm -f -- "$ancien"
done
journal "Backup end"
exit 0
