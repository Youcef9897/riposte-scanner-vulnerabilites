"""Contrôle d'accès (OWASP A01) : un client ou un visiteur peut-il atteindre des pages réservées au gérant ?

Le scanner se connecte avec les comptes de test fournis (un gérant, un client), explore les pages que
le gérant voit et que le client ne voit pas, puis vérifie si ces pages restent accessibles à un client,
à un visiteur non connecté, ou à un client dont le cookie « role » est forcé à « admin ».

Prudence (mêmes règles que les tests applicatifs) :
  - requêtes GET uniquement : aucune action qui modifie des données n'est déclenchée
    (changement de statut, modification de profil, suppression). Ces failles d'écriture se testent à la main ;
  - même hôte, sous l'adresse analysée, nombre de pages borné ;
  - les liens de déconnexion ou de suppression ne sont jamais suivis.
"""
import re
from urllib.parse import urljoin, urlparse

import requests

from . import config
from .applicatif import LIENS_EVITES, PAGES, _LIENS, _base, lire_formulaires

# Marqueurs d'une page qui refuse l'accès (le contrôle a bien fonctionné).
_REFUS = re.compile(r"(Acc[eè]s refus[eé]|Interdit|Forbidden|r[eé]serv[eé] au g[eé]rant)", re.I)
# Lien de déconnexion : présent seulement quand on est bien connecté.
_DECONNEXION = re.compile(r"(deconnexion|d%C3%A9connexion|d[eé]connexion|logout|se[- ]d[eé]connecter)", re.I)


def _est_login(corps: str) -> bool:
    """Vrai si la page est (ou renvoie vers) un formulaire de connexion."""
    return any(c["type"] == "password" for f in lire_formulaires(corps or "") for c in f["champs"])


def _accessible(reponse) -> bool:
    """Vrai si la réponse donne vraiment accès au contenu (200, ni page de connexion, ni accès refusé)."""
    if reponse is None or reponse.status_code != 200:
        return False
    corps = reponse.text or ""
    return not _est_login(corps) and not _REFUS.search(corps)


class _Explorateur:
    """Une session HTTP (un compte, ou aucun), bornée en nombre de requêtes."""

    def __init__(self, base: str, depart: str):
        self.base, self.depart = base, depart
        self.session = requests.Session()
        self.requetes = 0

    def get(self, url: str):
        if self.requetes >= config.ACCES_MAX_REQUETES:
            return None
        self.requetes += 1
        try:
            return self.session.get(url, timeout=config.DUREE_MAX_HTTP, allow_redirects=False, verify=False)
        except requests.RequestException:
            return None

    def dans_perimetre(self, url: str) -> bool:
        return url.startswith(self.base) and ".." not in url[len(self.base):]

    def forcer_role(self, valeur: str):
        """Force le cookie « role » à une valeur, en retirant d'abord tout cookie « role » existant."""
        hote = urlparse(self.depart).hostname
        for c in list(self.session.cookies):
            if c.name == "role":
                self.session.cookies.clear(c.domain, c.path, c.name)
        self.session.cookies.set("role", valeur, domain=hote, path="/")

    def connecter(self, email: str, mdp: str) -> bool:
        """Remplit le formulaire de connexion (jeton CSRF compris) et vérifie que la connexion a réussi."""
        url_login = self._page_connexion()
        r = self.get(url_login)
        if r is None:
            return False
        formulaires = [f for f in lire_formulaires(r.text) if any(c["type"] == "password" for c in f["champs"])]
        if not formulaires:
            return False
        form = formulaires[0]
        action = urljoin(url_login, form["action"] or url_login)
        donnees = {}
        for c in form["champs"]:
            if c["type"] in ("submit", "button", "image", "reset", "file", "checkbox", "radio"):
                continue
            if c["type"] == "password":
                donnees[c["nom"]] = mdp
            elif c["type"] == "email" or "mail" in c["nom"].lower():
                donnees[c["nom"]] = email
            elif c["type"] in ("text", "search"):
                donnees[c["nom"]] = email          # champ identifiant (e-mail)
            else:
                donnees[c["nom"]] = c["valeur"] or ""   # champs cachés : jeton CSRF, etc.
        try:
            self.session.post(action, data=donnees, timeout=config.DUREE_MAX_HTTP, allow_redirects=True, verify=False)
        except requests.RequestException:
            return False
        # Connexion réussie si la page d'accueil propose maintenant un lien de déconnexion.
        verif = self.get(self.depart)
        return verif is not None and bool(_DECONNEXION.search(verif.text or ""))

    def _page_connexion(self) -> str:
        """Cherche le lien de connexion sur la page d'accueil ; sinon essaie des noms courants."""
        r = self.get(self.depart)
        if r is not None:
            for lien in _LIENS.findall(r.text):
                cible = urljoin(self.depart, lien.strip()).split("#")[0]
                if re.search(r"(connexion|login|signin|se-connecter)", cible, re.I) and self.dans_perimetre(cible):
                    return cible
        return urljoin(self.base, "connexion.php")

    def explorer(self) -> set:
        """Ensemble des pages atteignables en suivant les liens, depuis l'état connecté courant."""
        pages, a_voir, vues = set(), [self.depart], set()
        while a_voir and len(vues) < config.ACCES_MAX_PAGES:
            url = a_voir.pop(0).split("#")[0].split("?")[0]
            if url in vues:
                continue
            vues.add(url)
            r = self.get(url)
            if r is None or r.status_code != 200 or "html" not in r.headers.get("Content-Type", "html"):
                continue
            pages.add(url)
            for lien in _LIENS.findall(r.text):
                suivant = urljoin(url, lien.strip()).split("#")[0].split("?")[0]
                if (self.dans_perimetre(suivant) and not LIENS_EVITES.search(suivant)
                        and PAGES.search(suivant) and suivant not in vues):
                    a_voir.append(suivant)
        return pages


def tester(cible, comptes: dict) -> dict | None:
    """comptes = {'admin': (email, mdp), 'client': (email, mdp)} ; les deux sont optionnels.

    Renvoie None si aucun compte gérant n'est fourni (le module ne s'applique pas).
    """
    admin = comptes.get("admin")
    client = comptes.get("client")
    if not admin or not admin[0]:
        return None

    base, depart = _base(cible.url), cible.url
    journal, ignore = [], ""

    # 1) Connexion du gérant (indispensable pour savoir quelles pages sont « réservées »).
    ex_admin = _Explorateur(base, depart)
    if not ex_admin.connecter(admin[0], admin[1]):
        return {"erreur": "La connexion avec le compte gérant a échoué : vérifie l'e-mail et le mot de passe.",
                "trouves": [], "pages_explorees": 0, "journal": journal}
    pages_admin = ex_admin.explorer()

    # 2) Pages que le client (ou un visiteur) ne voit pas dans les menus = candidates « réservées ».
    ex_client = None
    pages_client = set()
    if client and client[0]:
        ex_client = _Explorateur(base, depart)
        if ex_client.connecter(client[0], client[1]):
            pages_client = ex_client.explorer()
        else:
            ignore = "La connexion avec le compte client a échoué ; test limité au visiteur anonyme."
            ex_client = None
    ex_anon = _Explorateur(base, depart)
    pages_anon = ex_anon.explorer()

    candidates = set(pages_admin) - pages_client - pages_anon
    # Pages de gestion « cachées » (non listées dans les menus) : on les teste quand même.
    for nom in config.ACCES_CHEMINS:
        candidates.add(urljoin(base, nom))

    # 3) Pour chaque page réservée au gérant, est-elle atteignable autrement ?
    trouves = []
    for url in sorted(candidates):
        if not ex_admin.dans_perimetre(url):
            continue
        r_admin = ex_admin.get(url)
        if not _accessible(r_admin):
            continue                         # le gérant lui-même n'y accède pas : rien à comparer
        rel = url[len(base):] or "./"

        # a) visiteur non connecté
        if _accessible(ex_anon.get(url)):
            trouves.append({"page": rel, "portee": "anonyme",
                            "preuve": f"GET {rel} renvoie 200 sans aucune connexion"})
            journal.append(f"FUITE anonyme : {rel}")
            continue
        if ex_client is None:
            continue
        # b) client connecté (sans rien forcer)
        if _accessible(ex_client.get(url)):
            trouves.append({"page": rel, "portee": "client",
                            "preuve": f"GET {rel} renvoie 200 pour un compte client ordinaire"})
            journal.append(f"FUITE client : {rel}")
            continue
        # c) client dont le cookie « role » est forcé à admin (rôle contrôlé côté navigateur)
        ex_client.forcer_role("admin")
        force = _accessible(ex_client.get(url))
        ex_client.forcer_role("client")
        if force:
            trouves.append({"page": rel, "portee": "cookie",
                            "preuve": f"GET {rel} refusé à un client, mais accepté avec le cookie role=admin"})
            journal.append(f"FUITE cookie : {rel}")

    return {
        "comptes": [r for r in ("gérant" if admin and admin[0] else None,
                                "client" if ex_client else None) if r],
        "pages_explorees": len(pages_admin),
        "trouves": trouves,
        "ignore": ignore,
        "journal": journal,
    }
