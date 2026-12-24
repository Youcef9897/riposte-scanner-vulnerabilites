"""Tests du module de contrôle d'accès (vulnscan.acces).

La boutique corrigée (lab/boutique/app) est lancée avec le serveur intégré de PHP et une base SQLite
jetable. Le module doit s'y connecter, l'explorer, et n'y trouver AUCUNE page réservée accessible sans
les droits. Une copie où le contrôle d'accès est retiré sert à vérifier la détection.
"""
import shutil
import socket
import subprocess
import time
import types
from pathlib import Path

import pytest
import requests

from vulnscan import acces

APP = Path(__file__).resolve().parents[2] / "lab" / "boutique" / "app"
pytestmark = pytest.mark.skipif(shutil.which("php") is None or not APP.exists(), reason="php ou boutique absents")

ADMIN = ("admin@netstock.lab", "Gerant-Lab-4821")
CLIENT = ("alice@netstock.lab", "mDXDM9kKYTUjCUi")


def _port_libre():
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def _lancer(site: Path):
    base = site.parent / "netstock.sqlite"
    (site / "config.php").write_text(f"<?php return ['dsn' => 'sqlite:{base}'];\n", encoding="utf-8")
    subprocess.run(["php", str(site / "inc" / "installer.php")], check=True, capture_output=True)
    port = _port_libre()
    serveur = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(site)],
                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    url = f"http://127.0.0.1:{port}/"
    for _ in range(50):
        try:
            requests.get(url, timeout=1)
            break
        except requests.ConnectionError:
            time.sleep(0.1)
    return serveur, url, port


def _cible(url, port):
    c = types.SimpleNamespace()
    c.url, c.hote, c.schema, c.port = url, "127.0.0.1", "http", port
    c.adresses, c.est_locale = ["127.0.0.1"], True
    return c


@pytest.fixture
def boutique(tmp_path):
    site = tmp_path / "site"
    shutil.copytree(APP, site)
    serveur, url, port = _lancer(site)
    yield _cible(url, port)
    serveur.terminate()
    serveur.wait(timeout=5)


def test_version_corrigee_aucune_fuite(boutique):
    r = acces.tester(boutique, {"admin": ADMIN, "client": CLIENT})
    assert not r.get("erreur")
    assert r["comptes"] == ["gérant", "client"]
    assert r["pages_explorees"] >= 1
    assert r["trouves"] == []


def test_mauvais_mot_de_passe_gerant(boutique):
    r = acces.tester(boutique, {"admin": (ADMIN[0], "FAUX"), "client": ("", "")})
    assert r["erreur"]
    assert r["trouves"] == []


def test_sans_compte_gerant_module_inactif(boutique):
    assert acces.tester(boutique, {"admin": ("", ""), "client": CLIENT}) is None


def test_detection_sur_page_non_protegee(tmp_path):
    """Une page de gestion dont le contrôle d'accès est retiré doit être détectée."""
    site = tmp_path / "site"
    shutil.copytree(APP, site)
    # On retire la protection de gestion-clients.php (simule la version vulnérable).
    page = site / "gestion-clients.php"
    page.write_text(page.read_text(encoding="utf-8").replace("exiger_admin();", "// exiger_admin();"),
                    encoding="utf-8")
    serveur, url, port = _lancer(site)
    try:
        r = acces.tester(_cible(url, port), {"admin": ADMIN, "client": CLIENT})
        pages = {t["page"] for t in r["trouves"]}
        assert "gestion-clients.php" in pages
    finally:
        serveur.terminate()
        serveur.wait(timeout=5)


def test_compte_client_refuse_est_signale(boutique, faux_outils, tmp_path, monkeypatch):
    """Mot de passe client faux : le rapport web et le PDF doivent dire que le contrôle est incomplet."""
    import app as plateforme
    from vulnscan import config
    from vulnscan.cible import preparer_cible
    from vulnscan.rapport_pdf import generer_pdf
    from vulnscan.scan import Scan

    monkeypatch.setattr(config, "DOSSIER_SCANS", tmp_path / "scans")
    monkeypatch.setattr(config, "IA_ACTIVE", False)
    scan = Scan(preparer_cible(boutique.url, liste_blanche=["127.0.0.1"]),
                comptes={"admin": ADMIN, "client": (CLIENT[0], "FAUX")})
    scan.executer()
    assert scan.erreur == ""
    assert scan.resultat["acces"]["comptes"] == ["gérant"]

    page = plateforme.app.test_client().get(f"/scan/{scan.id}").get_data(as_text=True)
    assert "Contrôle d&#39;accès incomplet" in page or "Contrôle d'accès incomplet" in page
    assert "compte client a échoué" in page

    if shutil.which("pdftotext"):
        generer_pdf(scan.resultat, tmp_path / "rapport.pdf")
        texte = subprocess.run(["pdftotext", str(tmp_path / "rapport.pdf"), "-"], capture_output=True, text=True).stdout
        assert "Contrôle d'accès incomplet" in texte
