@include('partials.auth-login', [
    'title' => 'Reviewer Sign In - Werta',
    'badgeIcon' => 'bi-patch-check',
    'portalLabel' => 'Reviewer Portal',
    'heading' => 'Reviewer Sign In',
    'subheading' => 'For Werta\'s internal review panel.',
    'postUrl' => url('/reviewer/login'),
    'showRegisterLink' => false,
])
