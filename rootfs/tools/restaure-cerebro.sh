#!/bin/bash
# Restauration de la base de Cerebro depuis une sauvegarde (sauv-cerebro.sh, ou sauvegarde du démarrage).
# Usage, sur l'hôte :
#   docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh            # liste des sauvegardes
#   docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh <nom|n°>   # restauration
# Déroulé :
#   1. contrôle du fichier (gzip intact, dump complet) ;
#   2. confirmation : taper le nom de la sauvegarde ;
#   3. mode maintenance (page d'attente pour les utilisateurs et les postes) ;
#   4. sauvegarde de sécurité de la base actuelle (avant-restauration_…), arrêt si elle échoue ;
#   5. suppression des tables actuelles puis import de la sauvegarde ;
#   6. migrations Doctrine (base au niveau de la version installée), vidage du cache ;
#   7. fin du mode maintenance. En cas d'échec à l'étape 5 ou 6, le mode maintenance reste actif
#      et la commande pour revenir à la sauvegarde de sécurité est affichée.
#
# EN: restores the Cerebro database from a backup. Without argument: list of backups. Steps: file check,
#     confirmation (type the backup name), maintenance mode, safety backup of the current database, tables
#     dropped then import, Doctrine migrations and cache clear, end of maintenance (kept on failure).

set -u
[ -r /etc/cerebro/cerebro.env ] && . /etc/cerebro/cerebro.env

backup_dir="${CEREBRO_BACKUP_DIR:-/var/backups/cerebro}"
startup_dir="${MYSQL_BACKUP_DIR:-/echange/Bkp_base}"
app_dir="/var/www/cerebro"
maintenance="/run/cerebro/maintenance"
log="$backup_dir/sauvegarde.log"
db="${CEREBRO_MYSQL_DB:-cerebro}"

journal() { mkdir -p "$backup_dir"; echo "$(date '+%Y-%m-%d %H:%M:%S') [restore] $*" >> "$log"; }
sql() { MYSQL_PWD="$CEREBRO_MYSQL_PASSWORD" mariadb -h "${MARIADB_SERVER:-cerebrodb-git}" -P "${MARIADB_PORT:-3306}" -u "$CEREBRO_MYSQL_LOGIN" "$@"; }
console() { su -s /bin/bash www-data -c "php $app_dir/bin/console $* --no-interaction"; }

[ "$(id -u)" -eq 0 ] || { echo "ERREUR : à lancer en root (docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh)" >&2; exit 1; }

# Sauvegardes disponibles, de la plus récente à la plus ancienne / Available backups, newest first
liste() {
    { ls -1 "$backup_dir"/cerebro_*.sql.gz "$backup_dir"/avant-restauration_*.sql.gz 2>/dev/null
      ls -1 "$startup_dir"/*.sql.gz 2>/dev/null; } | while read -r f; do
        printf '%s\t%s\n' "$(stat -c %Y "$f")" "$f"
    done | sort -rn | cut -f2
}

afficher_liste() {
    local n=0 f type
    echo "Sauvegardes disponibles (la plus récente en premier) :"
    while read -r f; do
        n=$((n + 1))
        case "$(basename "$f")" in
            cerebro_*) type="quotidienne" ;;
            avant-restauration_*) type="avant restauration" ;;
            *) type="démarrage du conteneur" ;;
        esac
        printf '  %2d) %-45s %6s  %s  (%s)\n' "$n" "$(basename "$f")" "$(du -h "$f" | cut -f1)" "$(date -d "@$(stat -c %Y "$f")" '+%d/%m/%Y %H:%M')" "$type"
    done < <(liste)
    [ "$n" -gt 0 ] || echo "  (aucune, dans $backup_dir ni $startup_dir)"
    echo
    echo "Restaurer : /tools/restaure-cerebro.sh <n° ou nom>"
}

if [ $# -eq 0 ] || [ "$1" = "-h" ] || [ "$1" = "--help" ]; then
    afficher_liste
    exit 0
fi

# Fichier choisi : numéro de la liste, nom ou chemin / Chosen file: list number, name or path
choix="$1"
if [[ "$choix" =~ ^[0-9]+$ ]]; then
    fichier="$(liste | sed -n "${choix}p")"
elif [ -f "$choix" ]; then
    fichier="$choix"
else
    fichier="$(liste | grep -F "/$(basename "$choix")" | head -1)"
fi
if [ -z "${fichier:-}" ] || [ ! -f "$fichier" ]; then
    echo "ERREUR : sauvegarde introuvable : $choix" >&2
    echo >&2; afficher_liste >&2
    exit 1
fi
nom="$(basename "$fichier")"

# 1. Contrôle / Check
echo "=> Contrôle de $nom…"
if ! gzip -t "$fichier" 2>/dev/null || ! zcat "$fichier" | tail -n 3 | grep -q "Dump completed"; then
    echo "ERREUR : $nom est abîmée ou incomplète (gzip ou fin du dump). Restauration annulée." >&2
    exit 1
fi

# 2. Confirmation / Confirmation
if [ ! -t 0 ]; then
    echo "ERREUR : confirmation impossible sans terminal. Lancer avec : docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh $nom" >&2
    exit 1
fi
echo
echo "ATTENTION : la base « $db » va être REMPLACÉE par la sauvegarde :"
echo "    $fichier ($(du -h "$fichier" | cut -f1), $(date -d "@$(stat -c %Y "$fichier")" '+%d/%m/%Y %H:%M'))"
echo "Tout ce qui a été modifié dans Cerebro depuis sera perdu (une sauvegarde de sécurité est faite avant)."
echo
read -r -p "Pour confirmer, tapez le nom de la sauvegarde ($nom) : " reponse
if [ "$reponse" != "$nom" ]; then
    echo "Nom différent : restauration annulée, rien n'a été modifié."
    exit 1
fi

# 3. Mode maintenance (on ne retire à la fin que celui qu'on a posé) / Maintenance mode (only removed if we set it)
mkdir -p "$(dirname "$maintenance")"
maintenance_posee=0
if [ ! -e "$maintenance" ]; then
    echo "Restauration de la base en cours, Cerebro revient dans quelques minutes." > "$maintenance"
    maintenance_posee=1
fi
fin_maintenance() { [ "$maintenance_posee" -eq 1 ] && rm -f "$maintenance"; }
# Arrêt avant toute modification de la base : on retire le mode maintenance / Stop before any change: maintenance removed
trap 'fin_maintenance' EXIT
echo "=> Mode maintenance activé"
journal "Start: restore of $fichier"

# 4. Sauvegarde de sécurité / Safety backup
echo "=> Sauvegarde de sécurité de la base actuelle…"
if ! /bin/bash /tools/sauv-cerebro.sh --securite; then
    echo "ERREUR : sauvegarde de sécurité impossible, restauration annulée (base non modifiée)." >&2
    journal "ERROR: safety backup failed, restore cancelled"
    exit 1
fi
securite="$(ls -1 "$backup_dir"/avant-restauration_*.sql.gz 2>/dev/null | sort | tail -1)"
echo "   $securite"

# À partir d'ici la base est modifiée : en cas d'échec, le mode maintenance reste actif
# EN: from here the database is changed: on failure, maintenance mode stays on
trap - EXIT
echec() {
    echo >&2
    echo "ERREUR : $1" >&2
    echo "Le mode maintenance reste actif. Pour revenir à l'état d'avant :" >&2
    echo "    docker exec -it cerebro-webapp-git /tools/restaure-cerebro.sh $(basename "$securite")" >&2
    echo "Fin du mode maintenance : docker exec cerebro-webapp-git rm $maintenance" >&2
    journal "ERROR: $1 (maintenance mode kept)"
    exit 1
}

# 5. Suppression des tables actuelles (y compris celles créées après la sauvegarde), puis import
# EN: current tables dropped (including those created after the backup), then import
echo "=> Suppression des tables actuelles…"
tables="$(sql -N -B -e "SELECT CONCAT('\`', table_name, '\`') FROM information_schema.tables WHERE table_schema = '$db' AND table_type = 'BASE TABLE'" | paste -sd, -)"
vues="$(sql -N -B -e "SELECT CONCAT('\`', table_name, '\`') FROM information_schema.tables WHERE table_schema = '$db' AND table_type = 'VIEW'" | paste -sd, -)"
{
    echo "SET FOREIGN_KEY_CHECKS = 0;"
    [ -n "$vues" ] && echo "DROP VIEW IF EXISTS $vues;"
    [ -n "$tables" ] && echo "DROP TABLE IF EXISTS $tables;"
    echo "SET FOREIGN_KEY_CHECKS = 1;"
} | sql "$db" || echec "suppression des tables impossible"

echo "=> Import de $nom…"
zcat "$fichier" | sql "$db" || echec "import de $nom en erreur"

# 6. Migrations et cache / Migrations and cache
echo "=> Migrations (base au niveau de la version installée)…"
console cerebro:migrations:reprise >/dev/null 2>&1
console doctrine:migrations:migrate --allow-no-migration || echec "migrations en erreur"
console cache:clear >/dev/null 2>&1 || echo "   (avertissement : cache:clear en erreur)"

# 7. Fin / End
fin_maintenance
journal "Restore OK: $fichier (safety backup: $securite)"
echo
echo "Restauration terminée : base « $db » remise à l'état de $nom."
[ "$maintenance_posee" -eq 1 ] && echo "Mode maintenance désactivé." \
    || echo "Le mode maintenance était déjà actif avant la restauration : il est laissé (rm $maintenance pour le retirer)."
echo "Sauvegarde de sécurité de la base remplacée : $securite"
exit 0
