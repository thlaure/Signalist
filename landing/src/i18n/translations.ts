export const translations = {
  en: {
    meta: {
      title: 'Signalist: your favorite sites, summarized in one email a week',
      description:
        'Pick the sites you follow. Every week, get one email with the essentials and the links to the articles.',
    },
    nav: {
      features: 'How it works',
      pricing: 'Price',
      signIn: 'Sign in',
      cta: 'Create my account',
      home: 'Signalist, home',
    },
    hero: {
      badge: 'In testing: things can still break',
      headline: 'The sites you follow.',
      headlineAccent: 'One email a week.',
      subheadline:
        'Tell us which blogs and news sites you read. An AI goes through the new articles, and you get the essentials every week, on the day you choose, with the links.',
      primaryCta: 'Create my account',
      secondaryCta: 'See how it works',
      preview: {
        badge: 'Example',
        notice: 'Made-up email: these articles and sites do not exist.',
        subject: 'Your weekly email',
        articles: [
          {
            title: 'The town library now lends tools',
            source: 'Made-up local paper',
            summary:
              'You can borrow a drill or a saw with your library card. Loans last one week.',
          },
          {
            title: 'A new rule for freelance invoices',
            source: 'Made-up business blog',
            summary:
              'Invoices will need one more line from September. The article shows a sample.',
          },
          {
            title: 'Why this bakery stopped using plastic',
            source: 'Made-up food magazine',
            summary:
              'The shop moved to paper bags in spring. Its customers now bring their own boxes.',
          },
        ],
      },
    },
    features: {
      label: 'How it works',
      headline: 'Three steps, then it runs on its own',
      subheadline:
        'You choose the day and the time of the email. If there is nothing new, we send nothing.',
      items: [
        {
          headline: 'Add your sites',
          description:
            'Paste the address of a site or of an RSS feed. We look for its articles ourselves. It works with most blogs and news sites.',
        },
        {
          headline: 'Get your first email',
          description:
            'No need to wait a week. Turn on the summaries and the email, then ask for the first one once your sites have been read.',
        },
        {
          headline: 'Read the essentials',
          description:
            'We keep 8 articles at most, 2 per site, with a short summary and the link. The summary is in English, even when the article is in French.',
        },
      ],
    },
    extras: {
      label: 'If you want',
      headline: 'Make it yours',
      items: [
        {
          title: 'Change the screen',
          quote: '“Let me hide the articles I have read.”',
          description:
            'Say what you are missing. An AI writes the screen and you try it right away. You keep it, or you drop it. It gets things wrong sometimes: ask again.',
        },
        {
          title: 'Read as a team',
          quote: '',
          description:
            'Up to 5 people, you included, share 10 sites for free. Each of you gets the same email every week, and keeps their own on the side.',
        },
        {
          title: 'Connect your AI agent',
          quote: '',
          description:
            'Claude, or another agent, reads what you read here, and nothing else. It cannot change anything.',
        },
      ],
    },
    pricing: {
      label: 'Price',
      headline: 'Free up to 10 sites',
      subheadline: 'Premium will only add more sites. The email stays the same.',
      plans: [
        {
          name: 'Free',
          price: '€0',
          description: 'To follow a few sites.',
          cta: 'Create my account',
          featured: false,
          limits: [
            '10 sites',
            'One email a week, on the day you choose',
            'Summaries with the links',
            'All your past emails',
          ],
        },
        {
          name: 'Premium',
          price: 'No price yet',
          description:
            'We have not set the price, so you cannot subscribe for now. Start for free.',
          cta: 'Start for free',
          featured: true,
          limits: [
            '20 sites, taking turns when they publish a lot',
            'One email a week, on the day you choose',
            'The same summaries',
            'All your past emails',
          ],
        },
      ],
    },
    principles: {
      label: 'Good to know',
      headline: 'No surprises',
      items: [
        {
          title: 'An AI writes the summaries',
          description:
            'It can be wrong. Each summary comes with the link to its article, so you can check.',
        },
        {
          title: 'Nothing without your yes',
          description:
            'Summaries and emails are off at first. You turn them on, and off again whenever you want.',
        },
        {
          title: 'Leaving is easy',
          description:
            'Each email has a link to stop receiving them. You can also download your data or delete your account.',
        },
      ],
    },
    waitlist: {
      headline: 'Want to know when it opens?',
      subheadline:
        'Leave your email address. You confirm it with one click, and you can withdraw it at any time.',
      placeholder: 'you@example.com',
      button: 'Let me know',
      success:
        'Check your inbox and click the link to confirm. The same email lets you withdraw your address.',
      error: 'That did not work. Please try again later.',
      consent: 'I agree to receive news about Signalist by email. See the',
      privacyLink: 'privacy page',
    },
    footer: {
      features: 'How it works',
      pricing: 'Price',
      privacy: 'Privacy',
      terms: 'Terms',
      legal: 'Legal notice',
      contact: 'Contact',
    },
  },
  fr: {
    meta: {
      title: 'Signalist : tes sites préférés, résumés dans un mail par semaine',
      description:
        'Choisis les sites que tu suis. Chaque semaine, reçois un mail avec l’essentiel et les liens vers les articles.',
    },
    nav: {
      features: 'Comment ça marche',
      pricing: 'Prix',
      signIn: 'Se connecter',
      cta: 'Créer mon compte',
      home: 'Signalist, accueil',
    },
    hero: {
      badge: 'En test : ça peut encore casser',
      headline: 'Les sites que tu suis.',
      headlineAccent: 'Un mail par semaine.',
      subheadline:
        'Dis-nous quels blogs et quels journaux tu lis. Une IA parcourt les nouveaux articles, et tu reçois l’essentiel chaque semaine, le jour que tu choisis, avec les liens.',
      primaryCta: 'Créer mon compte',
      secondaryCta: 'Voir comment ça marche',
      preview: {
        badge: 'Exemple',
        notice: 'Mail inventé : ces articles et ces sites n’existent pas.',
        subject: 'Ton mail de la semaine',
        articles: [
          {
            title: 'La bibliothèque prête aussi des outils',
            source: 'Journal local inventé',
            summary:
              'Tu peux emprunter une perceuse ou une scie avec ta carte. Le prêt dure une semaine.',
          },
          {
            title: 'Une ligne de plus sur les factures',
            source: 'Blog pro inventé',
            summary:
              'Les indépendants devront ajouter une mention dès septembre. L’article donne un modèle.',
          },
          {
            title: 'Pourquoi cette boulangerie a arrêté le plastique',
            source: 'Magazine inventé',
            summary:
              'La boutique est passée aux sacs en papier au printemps. Ses clients viennent avec leurs boîtes.',
          },
        ],
      },
    },
    features: {
      label: 'Comment ça marche',
      headline: 'Trois étapes, et ça roule tout seul',
      subheadline:
        'Tu choisis le jour et l’heure du mail. S’il n’y a rien de neuf, on n’envoie rien.',
      items: [
        {
          headline: 'Ajoute tes sites',
          description:
            'Colle l’adresse d’un site ou d’un flux RSS. On cherche les articles nous-mêmes. Ça marche avec la plupart des blogs et des journaux.',
        },
        {
          headline: 'Reçois ton premier mail',
          description:
            'Pas besoin d’attendre une semaine. Active les résumés et le mail, puis demande le premier dès que tes sites sont lus.',
        },
        {
          headline: 'Lis l’essentiel',
          description:
            'On garde 8 articles maximum, 2 par site, avec un résumé court et le lien. Le résumé est en français, même si l’article est en anglais.',
        },
      ],
    },
    extras: {
      label: 'Si tu veux',
      headline: 'Fais-en ton outil',
      items: [
        {
          title: 'Change l’écran',
          quote: '« Je veux cacher les articles que j’ai lus. »',
          description:
            'Dis ce qui te manque. Une IA écrit l’écran et tu l’essaies tout de suite. Tu gardes, ou tu laisses tomber. Elle se plante parfois : redemande.',
        },
        {
          title: 'Lis en équipe',
          quote: '',
          description:
            'À 5 au maximum, vous partagez 10 sites, gratuitement. Chacun reçoit le même mail chaque semaine, et garde le sien à côté.',
        },
        {
          title: 'Branche ton agent IA',
          quote: '',
          description:
            'Claude ou un autre agent lit ce que tu lis ici, et rien d’autre. Il ne peut rien modifier.',
        },
      ],
    },
    pricing: {
      label: 'Prix',
      headline: 'Gratuit jusqu’à 10 sites',
      subheadline: 'Premium ajoutera juste des sites. Le mail reste le même.',
      plans: [
        {
          name: 'Gratuit',
          price: '0 €',
          description: 'Pour suivre quelques sites.',
          cta: 'Créer mon compte',
          featured: false,
          limits: [
            '10 sites',
            'Un mail par semaine, le jour que tu choisis',
            'Les résumés avec les liens',
            'Tous tes anciens mails',
          ],
        },
        {
          name: 'Premium',
          price: 'Pas encore de prix',
          description:
            'On n’a pas fixé le prix, donc tu ne peux pas encore t’abonner. Commence gratuitement.',
          cta: 'Commencer gratuitement',
          featured: true,
          limits: [
            '20 sites, à tour de rôle s’ils publient beaucoup',
            'Un mail par semaine, le jour que tu choisis',
            'Les mêmes résumés',
            'Tous tes anciens mails',
          ],
        },
      ],
    },
    principles: {
      label: 'Bon à savoir',
      headline: 'Pas de mauvaise surprise',
      items: [
        {
          title: 'C’est une IA qui résume',
          description:
            'Elle peut se tromper. Chaque résumé vient avec le lien de son article, pour que tu puisses vérifier.',
        },
        {
          title: 'Rien sans ton accord',
          description:
            'Au départ, les résumés et les mails sont coupés. Tu les actives, et tu les coupes quand tu veux.',
        },
        {
          title: 'Tu pars quand tu veux',
          description:
            'Chaque mail a un lien pour ne plus en recevoir. Tu peux aussi télécharger tes données ou supprimer ton compte.',
        },
      ],
    },
    waitlist: {
      headline: 'Tu veux savoir quand ça ouvre ?',
      subheadline:
        'Laisse ton adresse mail. Tu la confirmes d’un clic, et tu peux la retirer quand tu veux.',
      placeholder: 'toi@exemple.fr',
      button: 'Préviens-moi',
      success:
        'Regarde tes mails et clique sur le lien pour confirmer. Le même mail te permet de retirer ton adresse.',
      error: 'Ça n’a pas marché. Réessaie plus tard.',
      consent: 'J’accepte de recevoir des nouvelles de Signalist par mail. Voir la',
      privacyLink: 'page confidentialité',
    },
    footer: {
      features: 'Comment ça marche',
      pricing: 'Prix',
      privacy: 'Confidentialité',
      terms: 'Conditions',
      legal: 'Mentions légales',
      contact: 'Contact',
    },
  },
} as const;

export type Locale = keyof typeof translations;
export type Translations = (typeof translations)[Locale];
