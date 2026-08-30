<?php

if (!function_exists('eeSiteConfig')) {
  function eeSiteConfig()
  {
    static $config = null;

    if ($config === null) {
      $config = [
        'business_name' => 'EverythingEasy Technology',
        'brand_name' => 'EverythingEasy',
        'base_url' => 'https://everythingeasy.in',
        'domain' => 'everythingeasy.in',
        'logo_url' => 'https://everythingeasy.in/images/logo.webp',
        'email' => 'info@everythingeasy.in',
        'phone_display' => '+91 86308 40577',
        'phone_e164' => '+918630840577',
        'address_display' => 'Balawala, Dehradun, Uttarakhand, India',
        'street_address' => 'Balawala',
        'address_locality' => 'Dehradun',
        'address_region' => 'Uttarakhand',
        'address_country_code' => 'IN',
        'address_country_name' => 'India',
        'map_url' => 'https://www.google.com/maps/search/?api=1&query=Balawala%2C+Dehradun%2C+Uttarakhand%2C+India',
        'social_links' => [
          'facebook' => 'https://www.facebook.com/profile.php?id=61575148140871',
          'x' => 'https://x.com/Everythingeasy0',
          'linkedin' => 'https://www.linkedin.com/company/everythingeasy/',
          'instagram' => 'https://www.instagram.com/everythingeasy_technology/',
        ],
        'schema_same_as' => [
          'https://www.facebook.com/profile.php?id=61575148140871',
          'https://www.linkedin.com/company/everythingeasy/',
        ],
      ];
    }

    return $config;
  }
}

if (!function_exists('eeSiteEscape')) {
  function eeSiteEscape($value)
  {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('eeSiteAbsoluteUrl')) {
  function eeSiteAbsoluteUrl($path = '/')
  {
    $config = eeSiteConfig();
    $path = trim((string) $path);

    if ($path === '') {
      $path = '/';
    }

    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
      return $path;
    }

    if ($path[0] !== '/') {
      $path = '/' . $path;
    }

    return rtrim($config['base_url'], '/') . $path;
  }
}

if (!function_exists('eeSiteOrganizationId')) {
  function eeSiteOrganizationId()
  {
    return eeSiteAbsoluteUrl('/#organization');
  }
}

if (!function_exists('eeSiteJsonEncode')) {
  function eeSiteJsonEncode(array $data)
  {
    return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
  }
}

if (!function_exists('eeRenderJsonLd')) {
  function eeRenderJsonLd(array $data)
  {
    echo '<script type="application/ld+json">' . "\n";
    echo eeSiteJsonEncode($data);
    echo "\n</script>\n";
  }
}

if (!function_exists('eeSiteOrganizationSchema')) {
  function eeSiteOrganizationSchema()
  {
    $config = eeSiteConfig();

    return [
      '@context' => 'https://schema.org',
      '@type' => 'ProfessionalService',
      '@id' => eeSiteOrganizationId(),
      'name' => $config['business_name'],
      'url' => eeSiteAbsoluteUrl('/'),
      'logo' => [
        '@type' => 'ImageObject',
        'url' => $config['logo_url'],
      ],
      'image' => $config['logo_url'],
      'email' => $config['email'],
      'telephone' => $config['phone_e164'],
      'address' => [
        '@type' => 'PostalAddress',
        'streetAddress' => $config['street_address'],
        'addressLocality' => $config['address_locality'],
        'addressRegion' => $config['address_region'],
        'addressCountry' => $config['address_country_code'],
      ],
      'areaServed' => [
        '@type' => 'Country',
        'name' => $config['address_country_name'],
      ],
      'sameAs' => $config['schema_same_as'],
    ];
  }
}

if (!function_exists('eeSiteServiceSchema')) {
  function eeSiteServiceSchema($serviceName, $pageUrl, $description = '', $areaServed = null)
  {
    $schema = [
      '@context' => 'https://schema.org',
      '@type' => 'Service',
      'name' => (string) $serviceName,
      'serviceType' => (string) $serviceName,
      'url' => eeSiteAbsoluteUrl($pageUrl),
      'provider' => [
        '@id' => eeSiteOrganizationId(),
      ],
    ];

    $description = trim((string) $description);
    if ($description !== '') {
      $schema['description'] = $description;
    }

    if (is_array($areaServed) && !empty($areaServed)) {
      $schema['areaServed'] = $areaServed;
    } elseif (is_string($areaServed) && trim($areaServed) !== '') {
      $schema['areaServed'] = ['@type' => 'Place', 'name' => trim($areaServed)];
    }

    return $schema;
  }
}

if (!function_exists('eeSiteBreadcrumbSchema')) {
  function eeSiteBreadcrumbSchema(array $items)
  {
    $listItems = [];

    foreach ($items as $index => $item) {
      $name = trim((string) ($item['name'] ?? ''));
      $url = trim((string) ($item['url'] ?? ''));

      if ($name === '' || $url === '') {
        continue;
      }

      $listItems[] = [
        '@type' => 'ListItem',
        'position' => count($listItems) + 1,
        'name' => $name,
        'item' => eeSiteAbsoluteUrl($url),
      ];
    }

    return [
      '@context' => 'https://schema.org',
      '@type' => 'BreadcrumbList',
      'itemListElement' => $listItems,
    ];
  }
}

if (!function_exists('eeSiteWebPageSchema')) {
  function eeSiteWebPageSchema($name, $pageUrl, $description = '', $type = 'WebPage')
  {
    $schema = [
      '@context' => 'https://schema.org',
      '@type' => (string) $type,
      'name' => trim((string) $name),
      'url' => eeSiteAbsoluteUrl($pageUrl),
      'isPartOf' => [
        '@type' => 'WebSite',
        'name' => eeSiteConfig()['business_name'],
        'url' => eeSiteAbsoluteUrl('/'),
      ],
      'about' => [
        '@id' => eeSiteOrganizationId(),
      ],
    ];

    $description = trim((string) $description);
    if ($description !== '') {
      $schema['description'] = $description;
    }

    return $schema;
  }
}

if (!function_exists('eeSiteFooterServiceLinks')) {
  function eeSiteFooterServiceLinks()
  {
    return [
      ['label' => 'Digital Marketing', 'url' => '/services#digital-marketing'],
      ['label' => 'E-commerce', 'url' => '/services#ecommerce'],
      ['label' => 'Web Development', 'url' => '/services#web-development'],
      ['label' => 'App Development', 'url' => '/services#mobile-app-development'],
      ['label' => 'SEO Optimization', 'url' => '/services#seo-optimization'],
      ['label' => 'Custom Software', 'url' => '/services#custom-software'],
      ['label' => 'Services location Web', 'url' => '/services-locations'],
      ['label' => 'Other Countries Web', 'url' => '/country'],
      ['label' => 'Services location App', 'url' => '/it-applications-location'],
    ];
  }
}
