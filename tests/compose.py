"""Vérification locale de l’image Docker avec Compose, sans démon ni données de résidence."""
import argparse
import hashlib
import json
import os
import shutil
from pathlib import Path
import subprocess
import tempfile
import zipfile


def require(value, message):
    if not value:
        raise RuntimeError(message)


def check_template(root, engine, compose, run, env, cfg):
    template = ".env.mariadb.example" if engine == "mariadb" else ".env.example"
    sample = (Path(__file__).resolve().parents[1] / template).read_bytes()
    expected = {"COPRO_FINANCE_PORT": "8589"}
    if engine == "mariadb":
        expected.update(COPRO_FINANCE_DB_NAME="copro_finance", COPRO_FINANCE_DB_USER="copro_finance")
    settings = [s for s in sample.decode().splitlines() if s and not s.startswith("#")]
    require(sorted(settings) == sorted(f"{k}={v}" for k, v in expected.items()), "Réglage imprévu dans " + template)
    # Le bloc grand public télécharge exactement un fichier, appelé compose.yaml.
    project = root / engine
    project.mkdir()
    source = "compose.mariadb.yaml" if engine == "mariadb" else "compose.yaml"
    shutil.copyfile(root / source, project / "compose.yaml")
    env.pop("COMPOSE_DISABLE_ENV_FILE")
    try:
        args = [*compose, "-p", "copro-test", "--project-directory", str(project), "config", "--format", "json"]
        plain = json.loads(run(*args))
        (project / ".env").write_bytes(sample)
        demo = json.loads(run(*args))
    finally:
        env["COMPOSE_DISABLE_ENV_FILE"] = "1"
    if engine == "mariadb":
        application = demo["services"]["web"]["environment"]
        database = demo["services"]["db"]["environment"]
        require(application["COPRO_FINANCE_DB_HOST"] == "db" and application.get("COPRO_FINANCE_DB_PORT","3306") == "3306",
                "Adresse de la base")
        require(application["COPRO_FINANCE_DB_PASSWORD_FILE"] == database["MARIADB_PASSWORD_FILE"] == "/run/secrets/application"
                and database["MARIADB_ROOT_PASSWORD_FILE"] == "/run/db-admin/root"
                and not any("PASSWORD" in k and not k.endswith("_FILE") for k in (*database, *application)),
                "Les mots de passe doivent rester dans des fichiers privés")
        for app_key, db_key in (("COPRO_FINANCE_DB_NAME", "MARIADB_DATABASE"), ("COPRO_FINANCE_DB_USER", "MARIADB_USER")):
            require(application[app_key] == database[db_key] == expected[app_key], "Liaison de la base")
        env.update(COPRO_FINANCE_DB_NAME="test_db", COPRO_FINANCE_DB_USER="test_user")
        try:
            custom = json.loads(run(*compose, "-p", "copro-test", "-f", "compose.mariadb.yaml",
                                    "config", "--format", "json"))["services"]
            require(custom["db"]["environment"]["MARIADB_DATABASE"] == custom["web"]["environment"]["COPRO_FINANCE_DB_NAME"] == "test_db"
                    and custom["db"]["environment"]["MARIADB_USER"] == custom["web"]["environment"]["COPRO_FINANCE_DB_USER"] == "test_user",
                    "Nom et compte MariaDB personnalisés")
        finally:
            del env["COPRO_FINANCE_DB_NAME"], env["COPRO_FINANCE_DB_USER"]
    require(demo == plain, "Configuration Compose inattendue avec " + template)
    for service in (plain, cfg):
        for mount in service["services"]["web"]["volumes"]:
            if mount["type"] == "bind":
                folder = project if service is plain else root
                require(Path(mount["source"]) == folder / Path(mount["target"]).name, "Chemin relatif au projet")
    print(template, "· sélection des services et paramètres vérifiés")


def verify(archive, php, compose, output=None):
    env = {k: v for k, v in os.environ.items() if not k.startswith(("ORIGINE_", "COMPOSE_", "DOCKER_", "COPRO_FINANCE_"))}
    env["COMPOSE_DISABLE_ENV_FILE"] = "1"
    with tempfile.TemporaryDirectory(prefix="copro-compose-") as temp:
        root = Path(temp)
        def run(*cmd):
            return subprocess.run(cmd, check=True, stdout=subprocess.PIPE, cwd=root, env=env, timeout=60).stdout

        expected = Path(str(archive) + ".sha256").read_text().split()[0]
        require(hashlib.sha256(archive.read_bytes()).hexdigest() == expected, "Empreinte incorrecte")
        with zipfile.ZipFile(archive) as z:
            require(not any(n.startswith(("var/", ".tools/", "config/local", ".env")) for n in z.namelist()), "Données privées")
            z.extractall(root)
        for item in ("Dockerfile",".dockerignore","compose.yaml","compose.image.yaml","compose.mariadb.yaml",
                     "docker/launch.c","docker/prepare.php","docker/health.php","docker/smoke.php","docker/apache.conf","docker/copro-finance.ini"):
            (root/item).parent.mkdir(exist_ok=True,parents=True)
            shutil.copyfile(Path(__file__).resolve().parents[1]/item,root/item)
        if output:
            shutil.copytree(root,output)
        version = archive.name.removeprefix("Copro-Finance-").removesuffix(".zip")
        # Les deux modèles doivent pointer vers la même image de livraison.
        image = run(*compose, "-p", "copro-test", "-f", "compose.yaml", "config", "--images", "web").decode().strip()
        require(image == "ghcr.io/mikapst/copro-finance:" + version, "Sélection de l'image du portail pour le README")
        for engine in ("sqlite", "mariadb"):
            run(php, "docker/prepare.php", *([] if engine == "sqlite" else [engine]))
            secrets = root / "var" / ("docker-" + engine)
            require(all(len(s.read_bytes()) == 64 for s in secrets.iterdir()), "Secret de test invalide")
            args = ["-p", "copro-test", "-f", "compose.mariadb.yaml" if engine=="mariadb" else "compose.yaml"]
            cfg = json.loads(run(*compose, *args, "config", "--format", "json"))
            check_template(root, engine, compose, run, env, cfg)
            default = cfg["services"]["web"]["environment"]
            require(default["COPRO_FINANCE_ALLOW_HTTP_LAN"] == "1" and default["COPRO_FINANCE_PORTAL"] == "auto"
                    and default["COPRO_FINANCE_PORT"] == "8589", "Accès par défaut sans IP ni .env")
            lan = dict(COPRO_FINANCE_ALLOW_HTTP_LAN="1", COPRO_FINANCE_BIND_IP="192.168.1.20",
                       COPRO_FINANCE_PORT="8589", COPRO_FINANCE_PORTAL="http://192.168.1.20:8589")
            env.update(lan)
            web_lan = json.loads(run(*compose, *args, "config", "--format", "json"))["services"]["web"]
            require(web_lan["ports"][0]["host_ip"] == lan["COPRO_FINANCE_BIND_IP"]
                    and str(web_lan["ports"][0]["published"]) == lan["COPRO_FINANCE_PORT"]
                    and web_lan["environment"]["COPRO_FINANCE_PORTAL"] == lan["COPRO_FINANCE_PORTAL"]
                    and web_lan["environment"]["COPRO_FINANCE_ALLOW_HTTP_LAN"] == "1"
                    and "COPRO_FINANCE_BIND_IP" not in web_lan["environment"], "Activation HTTP LAN")
            for key in lan:
                del env[key]
            folder = root / "appdata"
            env.update(COPRO_FINANCE_BIND_IP="192.168.1.20", COPRO_FINANCE_PORT="8589",
                       COPRO_FINANCE_ALLOW_HTTP_LAN="1", COPRO_FINANCE_DATA_DIR=str(folder))
            host = json.loads(run(*compose, *args, "config", "--format", "json"))["services"]["web"]
            bind = [v for v in host["volumes"] if v["type"]=="bind"]
            require(len(bind)==3 and all(Path(v["source"])==folder/Path(v["target"]).name for v in bind)
                    and host["environment"]["COPRO_FINANCE_PORTAL"] == "auto", "Dossier parent personnalisé")
            env.update(COPRO_FINANCE_BIND_IP="127.0.0.1", COPRO_FINANCE_ALLOW_HTTP_LAN="0",
                       COPRO_FINANCE_PROXY_CIDR="192.0.2.10/32", COPRO_FINANCE_PORTAL="https://finance.example.test")
            tls = json.loads(run(*compose, *args, "config", "--format", "json"))["services"]["web"]
            require(tls["ports"][0]["host_ip"]=="127.0.0.1" and all(tls["environment"][key]==env[key]
                    for key in ("COPRO_FINANCE_ALLOW_HTTP_LAN","COPRO_FINANCE_PROXY_CIDR","COPRO_FINANCE_PORTAL")),
                    "Proxy HTTPS et restriction du port local")
            del env["COPRO_FINANCE_PROXY_CIDR"],env["COPRO_FINANCE_PORTAL"]
            for key in ("COPRO_FINANCE_BIND_IP","COPRO_FINANCE_PORT","COPRO_FINANCE_ALLOW_HTTP_LAN","COPRO_FINANCE_DATA_DIR"):
                del env[key]
            env["ORIGINE_PORT"] = "19001"
            legacy = json.loads(run(*compose, *args, "config", "--format", "json"))["services"]["web"]
            require(str(legacy["ports"][0]["published"]) == "19001"
                    and legacy["environment"]["COPRO_FINANCE_PORT"] == "19001", "Port historique")
            env["COPRO_FINANCE_PORT"] = "19002"
            current = json.loads(run(*compose, *args, "config", "--format", "json"))["services"]["web"]
            require(str(current["ports"][0]["published"]) == "19002"
                    and current["environment"]["COPRO_FINANCE_PORT"] == "19002", "Priorité du port actuel")
            del env["ORIGINE_PORT"], env["COPRO_FINANCE_PORT"]
            require(cfg["services"]["web"]["image"]=="ghcr.io/mikapst/copro-finance:"+version
                    and "build" not in cfg["services"]["web"], "Image GHCR directe de la version")
            image_args = [*args, "-f", "compose.image.yaml", "config", "--format", "json"]
            missing = subprocess.run([*compose, *image_args], cwd=root, env=env, timeout=60, capture_output=True)
            require(missing.returncode != 0 and b"COPRO_FINANCE_IMAGE" in missing.stderr,
                    "Une image explicite est requise")
            env["COPRO_FINANCE_IMAGE"] = "copro-finance:" + version
            loaded = json.loads(run(*compose, *image_args))
            loaded_web = loaded["services"]["web"]
            require(loaded_web["image"] == "copro-finance:" + version
                    and loaded_web["pull_policy"] == "never", "Image locale de la livraison")
            require(loaded_web["environment"] == cfg["services"]["web"]["environment"], "Paramètres de l'image")
            env["COPRO_FINANCE_IMAGE"] = "ghcr.io/mikapst/copro-finance:" + version
            registry = json.loads(run(*compose, *image_args))
            loaded_web["image"] = env.pop("COPRO_FINANCE_IMAGE")
            if engine == "mariadb":
                loaded["services"]["prepare"]["image"] = loaded_web["image"]
            require(registry == loaded, "Seule la référence de l’image doit changer pour GHCR")
            services = cfg["services"]
            web = services["web"]
            require(web["environment"]["COPRO_FINANCE_DB_DRIVER"] == engine, "Sélection du moteur")
            require(web.get("read_only") and web.get("cap_drop") == ["ALL"], "Droits du serveur")
            require(len(web["ports"]) == 1 and web["ports"][0]["host_ip"] == "0.0.0.0"
                    and str(web["ports"][0]["published"])=="8589" and web["ports"][0]["target"]==8080, "Exposition du port")
            require(web["user"]=="0:0" and set(web["cap_add"])=={"CHOWN","DAC_OVERRIDE","FOWNER","SETGID","SETUID"}
                    and "no-new-privileges:true" in web["security_opt"], "Préparation des montages")
            mounts = {v["source"]: v for v in web["volumes"]}
            directories = {str(root / name) for name in ("config","documents","storage")}
            require(all(mounts[src]["type"]=="bind" and mounts[src]["target"]=="/var/lib/copro-finance/"+Path(src).name
                        for src in directories), "Trois sous-dossiers privés")
            require(not web.get("secrets") and not cfg.get("secrets"), "Aucun fichier secret à préparer")
            if engine == "mariadb":
                db = services["db"]
                require(not db.get("ports") and cfg["networks"]["database"]["internal"], "Exposition de MariaDB")
                require("db" in web["depends_on"] and "database" in web["networks"], "Réseau de données")
                sql = {v["source"]:v for v in db["volumes"]}
                require(set(mounts)==directories|{"db_application"} and mounts["db_application"]["read_only"]
                        and mounts["db_application"]["target"]=="/run/secrets", "Accès minimal du portail")
                require(sql["db_admin"]["read_only"] and sql["db_admin"]["target"]=="/run/db-admin"
                        and sql["db_application"]["read_only"], "Volumes SQL privés")
                init = services["prepare"]
                require(init["network_mode"]=="none" and init["image"]==web["image"] and init["read_only"]
                        and init["command"]==["php","docker/prepare.php","--database"]
                        and {v["source"] for v in init["volumes"]}=={"db_application","db_admin"}
                        and db["depends_on"]["prepare"]["condition"]=="service_completed_successfully", "Isolation de la préparation")
            else:
                require(set(services)=={"web"} and set(mounts)==directories, "SQLite avec un service et trois montages")
            print(engine, "· image directe, archive locale, GHCR, droits, port 8589, dossiers et secrets validés")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("--php", default="php")
    parser.add_argument("--compose", help="Chemin de Docker Compose autonome")
    parser.add_argument("--output",type=Path)
    args = parser.parse_args()
    verify(args.archive, args.php, [args.compose] if args.compose else ["docker", "compose"],args.output)
