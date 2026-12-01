<meta name="p:domain_verify" content="4fdf87ae9998f70219e42d948c36f257"/>
<?php
$currentNavSection = isset($currentNavSection) ? (string) $currentNavSection : '';
$currentPageName = basename($_SERVER['PHP_SELF'] ?? '');

if (!function_exists('eeIsNavSectionActive')) {
  function eeIsNavSectionActive($section, $currentNavSection, $currentPageName)
  {
    if ($currentNavSection !== '') {
      return $currentNavSection === $section;
    }

    $sectionMap = [
      'home' => ['index.php'],
      'about' => ['about.php'],
      'services' => ['services.php', 'it-services.php'],
      'portfolio' => ['portfolio.php'],
      'blog' => ['blog.php', 'blog-detail.php'],
      'contact' => ['contact.php'],
      'career' => ['career.php'],
    ];

    return isset($sectionMap[$section]) && in_array($currentPageName, $sectionMap[$section], true);
  }
}
?>
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm fixed-top">
  <div class="container">
    <a class="navbar-brand fw-bold text-primary" href="/" aria-label="EverythingEasy Technology home">
      <img
        src="/images/logo.webp"
        alt="EverythingEasy Technology logo"
        class="navbar-logo"
      />
      EverythingEasy
    </a>
    <button
      class="navbar-toggler"
      type="button"
      data-bs-toggle="collapse"
      data-bs-target="#navbarNav"
    >
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('home', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/">Home</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('about', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/about">About</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('services', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/services">Services</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('portfolio', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/portfolio">Portfolio</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('blog', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/blog">Blog</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('contact', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/contact">Contact</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?php echo eeIsNavSectionActive('career', $currentNavSection, $currentPageName) ? 'active' : ''; ?>" href="/career">Career</a>
        </li>
        <li class="nav-item">
          <a class="btn btn-primary ms-2" href="/#quote">Get Quote</a>
        </li>
      </ul>
    </div>
  </div>
</nav>
