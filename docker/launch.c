/* Deux entrées de l’image Linux. Seul copro-start prépare le montage.
 * Même docker exec … php lance l’interpréteur comme www-data. */
#define _GNU_SOURCE
#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <grp.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/prctl.h>
#include <sys/stat.h>
#include <unistd.h>

#define DATA "/var/lib/copro-finance"
#define WEB 33

static void fail(const char *reason) {
    fprintf(stderr, "Copro Finance · %s\n", reason);
    exit(EXIT_FAILURE);
}

static int entries(int fd, int parent) {
    DIR *dir = fdopendir(dup(fd));
    if (!dir) fail("Lecture du dossier de données impossible.");
    int count = 0;
    struct dirent *item;
    errno = 0;
    while ((item = readdir(dir))) {
        const char *name = item->d_name;
        if (!strcmp(name, ".") || !strcmp(name, "..")) continue;
        if (parent && strcmp(name, "config") && strcmp(name, "documents") && strcmp(name, "storage"))
            fail("Utilisez un dossier dédié ou conservez le montage de votre ancienne installation.");
        ++count;
    }
    if (errno) fail("Lecture incomplète du dossier de données.");
    closedir(dir);
    return count;
}

static void prepare(void) {
    const int flags = O_RDONLY | O_DIRECTORY | O_NOFOLLOW | O_CLOEXEC;
    int base = open(DATA, flags);
    if (base < 0) fail("Montage indisponible.");
    int count = entries(base, 1);
    if (count != 0 && count != 3)
        fail("Dossiers incomplets. Vérifiez le montage Docker (-v /dossier/hote:" DATA "). "
             "Utilisez un dossier dédié vide ou retrouvez ensemble config/, documents/ et storage/ de votre installation.");
    const char *names[] = {"config", "documents", "storage"};
    int dirs[3], empty = 1;
    for (int i = 0; i < 3; ++i) {
        if (!count && mkdirat(base, names[i], 0700))
            fail("Impossible de créer config/, documents/ et storage/. Vérifiez les droits d’écriture et le montage en lecture seule.");
        dirs[i] = openat(base, names[i], flags);
        if (dirs[i] < 0) fail("Dossier privé inaccessible ou lié.");
        if (entries(dirs[i], 0)) empty = 0;
    }
    /* Ni changement récursif ni modification du dossier hôte ou de données existantes.
     * Les trois montages créés par Compose arrivent vides et appartiennent à root. */
    for (int i = 0; i < 3; ++i) {
        if (empty && (fchmod(dirs[i], 0700) || fchown(dirs[i], WEB, WEB)))
            fail("Droits insuffisants pour réserver config/, documents/ et storage/ au compte www-data (UID 33).");
        close(dirs[i]);
    }
    close(base);
}

int main(int argc, char **argv) {
    const int cli = !strcmp(basename(argv[0]), "php");
    if (prctl(PR_SET_NO_NEW_PRIVS, 1, 0, 0, 0)) fail("Isolation du processus impossible.");
    if (geteuid() == 0) {
        if (!cli) {
            prepare();
            /* Apache rouvre ses journaux via /proc/self/fd après la baisse de privilèges.
             * Seuls les tubes de sortie de Docker sont concernés, jamais un fichier. */
            for (int fd = STDOUT_FILENO; fd <= STDERR_FILENO; ++fd) {
                struct stat st;
                if (!fstat(fd, &st) && S_ISFIFO(st.st_mode) && st.st_uid == 0 &&
                    fchown(fd, WEB, WEB)) fail("Accès aux journaux Docker impossible.");
            }
        }
        if (setgroups(0, NULL) || setgid(WEB) || setuid(WEB) || geteuid() != WEB)
            fail("Démarrage non privilégié impossible.");
    }
    if (cli) execv("/usr/local/bin/php-real", argv);
    else if (argc == 1) execl("/bin/sh", "sh", "-ec",
        "export COPRO_FINANCE_PROXY_CIDR=\"${COPRO_FINANCE_PROXY_CIDR:-${ORIGINE_PROXY_CIDR:-127.0.0.1/32}}\"; "
        "php docker/prepare.php --start; exec apache2-foreground", (char *)NULL);
    fail("Commande de démarrage indisponible.");
}
