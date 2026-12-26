# PrestaShop Marketplace - fiche produit, français

Version 0.3.0. Traduction de `MARKETPLACE_LISTING_EN.md`; modifier les quatre langues ensemble.

## Nom

Chatbot IA pour WhatsApp et Instagram - DoWaba

## Description courte

Chatbot IA qui répond à vos clients sur WhatsApp et Instagram 24h/24 avec les prix, le stock et le suivi de commande de votre boutique. Il peut aussi prendre des commandes. Sans abonnement : vous payez à la réponse.

## Avantages pour le marchand

Vos clients posent déjà leurs questions sur WhatsApp et Instagram : est-ce en stock ? quelle taille ? où est mon colis ? DoWaba AI leur répond à toute heure, avec les vraies données de votre boutique.

- Répondez plus vite : l'assistant répond jour et nuit, même quand vous préparez vos colis.
- Vendez dans la discussion : il montre les produits avec photo, prix et lien, et peut préparer une commande. La commande est créée uniquement après le oui du client.
- Des données toujours justes : prix, déclinaisons et stock sont lus dans votre boutique au moment de la question. Aucun export de catalogue, aucune copie à mettre à jour.
- Vous gardez le contrôle : lecture et prise de commande sont deux réglages séparés. La prise de commande est désactivée tant que vous ne l'activez pas.
- Sans abonnement : rechargez du crédit et payez à la réponse, ou utilisez votre propre clé Gemini ou OpenAI.

## Avantages pour les clients

- Une réponse rapide, dans l'application qu'ils utilisent tous les jours.
- Photos, tailles, couleurs et stock sans chercher sur le site.
- Statut de commande et suivi du colis sans attendre les heures d'ouverture.
- Un récapitulatif clair avec livraison et total avant chaque commande.

## Fonctionnalités

Produits
- Recherche par mots, catégorie, référence ou EAN
- Fiche avec photos, caractéristiques et toutes les déclinaisons, chacune avec son prix et son stock
- Comparaison de 2 ou 3 produits
- Vérification du stock

Commandes
- Statut de commande avec articles, transporteur et lien de suivi
- Commande dans la discussion : vraies taxes, vrais frais de vos transporteurs, montant minimum, récapitulatif et confirmation
- Paiement à la livraison, par virement ou par chèque, selon la configuration de votre boutique. Pour la carte bancaire, l'assistant envoie le lien du produit
- Compatible avec la commande en tant qu'invité, les états et provinces, et le numéro d'identification quand le pays l'exige

Clients
- Reconnaît sur WhatsApp les clients existants grâce à leur numéro vérifié
- Leur rappelle les produits laissés dans le panier quand ils écrivent
- Les données d'une commande sont données uniquement avec l'e-mail de la commande ou, sur WhatsApp, au numéro de la commande

Sécurité
- La clé API est conservée uniquement sous forme de hachage ; restriction par IP en option
- Deux confirmations simultanées créent une seule commande
- Journal des requêtes sans données client, effacé automatiquement

Langues
- Pages du module en français, anglais, espagnol, italien, allemand, polonais et turc
- L'assistant répond dans la langue du client

## Installation

1. Installez le module et cliquez sur Configurer. Vous retrouvez ensuite la page dans le menu : SAV > DoWaba AI.
2. Cliquez sur « Commencer », saisissez votre adresse e-mail, puis le code à 6 chiffres reçu. Votre compte DoWaba est ouvert.
3. Sur la même page, demandez à votre assistant un produit de votre boutique.
4. Connectez WhatsApp ou Instagram.

Vous faites tout cela dans votre back-office. Rien n'est envoyé à DoWaba avant que vous cliquiez sur « Commencer » ; la page indique ce qui sera envoyé.

La connexion prend quelques minutes. WhatsApp ou Instagram peut demander plus de temps pour valider votre numéro ou votre compte.

## Autres (coûts et prérequis)

- L'assistant fonctionne sur le service DoWaba. Un compte DoWaba gratuit est nécessaire. Le panneau DoWaba existe en français.
- Les réponses de l'IA sont payantes en plus de cet achat : crédit prépayé à partir de 5 USD, ou votre propre clé Gemini ou OpenAI. Les nouveaux comptes reçoivent un petit crédit d'essai. Quand le crédit est épuisé, l'assistant se met en pause ; aucun prélèvement automatique.
- WhatsApp peut facturer ses propres frais, par exemple pour les messages de campagne.
- La boutique doit être accessible sur Internet en https.
- PHP 7.1 ou plus récent.

## Mots-clés

whatsapp, chatbot, chatbot ia, instagram, discussion en ligne, chatgpt, service client, suivi de commande, panier abandonné, assistant virtuel
