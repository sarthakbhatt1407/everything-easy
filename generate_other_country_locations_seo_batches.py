from __future__ import annotations

import csv
import hashlib
import json
import math
from dataclasses import dataclass
from io import StringIO
from pathlib import Path
from typing import Iterable


SOURCE_SQL = Path("other_country_locations.sql")
OUTPUT_DIR = Path("other_country_locations_seo_batches")
AUDIT_FILE = Path("other_country_locations_seo_audit.md")
COMBINED_FILE = Path("other_country_locations_seo_combined.sql")
BATCH_SIZE = 500
SITE_URL = "https://everythingeasy.in"
CANONICAL_PREFIX = f"{SITE_URL}/it-services"
OG_IMAGE = f"{SITE_URL}/images/website_development.jpg"
TWITTER_IMAGE = f"{SITE_URL}/images/website_development.webp"

FIELD_ORDER = [
    "id",
    "location_name",
    "city_name",
    "state",
    "country",
    "postal_code",
    "latitude",
    "longitude",
    "slug",
    "meta_title",
    "meta_description",
    "meta_keyword",
    "h1_title",
    "page_title",
    "short_description",
    "content",
    "og_title",
    "og_description",
    "og_image",
    "canonical_url",
    "robots",
    "schema_type",
    "schema_json",
    "faq_json",
    "area_served",
    "image",
    "image_alt",
    "banner_image",
    "review_rating",
    "review_count",
    "priority",
    "changefreq",
    "lastmod",
    "status",
    "created_at",
    "updated_at",
]

IMPORTANT_FIELDS = [
    "meta_description",
    "meta_keyword",
    "page_title",
    "short_description",
    "content",
    "og_title",
    "og_description",
    "og_image",
    "canonical_url",
    "schema_type",
    "schema_json",
    "faq_json",
    "area_served",
    "image_alt",
]

REGION_MAP = {
    "Northeast": {"CT", "DC", "DE", "MA", "MD", "ME", "NH", "NJ", "NY", "PA", "RI", "VT"},
    "Midwest": {"IA", "IL", "IN", "KS", "MI", "MN", "MO", "ND", "NE", "OH", "SD", "WI"},
    "South": {"AL", "AR", "FL", "GA", "KY", "LA", "MS", "NC", "OK", "PR", "SC", "TN", "TX", "VA", "WV"},
    "West": {"AK", "AZ", "CA", "CO", "HI", "ID", "MT", "NM", "NV", "OR", "UT", "WA", "WY"},
}

OPENING_VARIANTS = [
    "A strong website is often the first real sales conversation a business has with a potential customer.",
    "For many companies, the website is the place where trust is won or lost before a call ever happens.",
    "When people compare providers online, the businesses with clear messaging and better user experience usually win the enquiry.",
    "Your website should do more than look presentable. It should explain your offer, build confidence, and make it easy to take the next step.",
    "A modern business website needs to support marketing, sales, and customer experience at the same time.",
    "Digital competition is not just about being visible. It is about giving prospects a better path from search to enquiry.",
]

MARKET_VARIANTS = [
    "Whether you serve a dense metro audience or a smaller service area around {city}, buyers still expect a professional, fast, mobile-friendly experience.",
    "Businesses targeting customers in and around {city} need web pages that load quickly, communicate value clearly, and guide visitors toward a call, form submission, or purchase.",
    "In {city}, a polished web presence helps companies look established, dependable, and easier to choose when prospects compare multiple options.",
    "If your audience in {city} is finding you through search, referrals, or social media, the website has to reinforce credibility the moment somebody lands on the page.",
    "For companies working across {city} and nearby areas, the website often becomes the hub that connects enquiries, campaigns, and everyday sales activity.",
]

SERVICE_VARIANTS = [
    "Our web development work is built around outcomes that matter to growing businesses: better lead quality, stronger conversion rates, cleaner page structure, and easier ongoing updates.",
    "EverythingEasy focuses on websites that are practical as well as polished, combining strategy, design, development, content structure, and technical SEO foundations in one build.",
    "We approach each website as a business asset, not a brochure. That means clearer positioning, more useful page architecture, smarter calls to action, and stronger performance on mobile devices.",
    "The goal is not to add unnecessary features. It is to launch a site that helps people understand your offer quickly and gives them confidence to contact you or buy from you.",
    "Our team balances design quality with performance, maintainability, and search readiness so your website can support both immediate enquiries and long-term growth.",
]

DESIGN_VARIANTS = [
    "The design phase focuses on hierarchy, readability, trust signals, and conversion flow. Visitors should understand what you do, who you help, and why they should choose you within seconds.",
    "Effective design is not just color and layout. It is the structure of the story: what the visitor sees first, what proof appears next, and how naturally the page moves toward action.",
    "We design websites to feel modern and credible while still being easy for real customers to use on phones, tablets, and desktops.",
    "Good web design removes friction. Navigation becomes clearer, service pages become easier to scan, and contact paths become more obvious.",
    "Every page should feel intentional. Headlines, sections, spacing, and calls to action need to support business goals rather than compete for attention.",
]

DEVELOPMENT_VARIANTS = [
    "On the development side, we build responsive layouts, service pages, landing pages, contact funnels, CMS-driven sections, and custom functionality based on how the business operates.",
    "Development can include custom page templates, scalable CMS implementation, booking or quote forms, ecommerce modules, CRM connections, and structured service-page systems.",
    "We can support brochure websites, lead-generation sites, ecommerce storefronts, and custom business web applications depending on the complexity of your workflow.",
    "Our build process covers the essentials that affect real-world performance: responsive front-end code, reliable forms, clean page markup, and maintainable content structures.",
    "For businesses that need more than a basic marketing site, we can shape custom development around internal processes, customer journeys, and operational efficiency.",
]

STACK_VARIANTS = [
    "Depending on the project, we can recommend WordPress for flexible content editing, Laravel for custom workflows, lightweight custom front-end builds for speed, or ecommerce platforms for catalog-driven stores.",
    "Technology choices should match business needs. Some companies need a straightforward CMS, while others benefit from custom Laravel development, integrations, or a more tailored admin workflow.",
    "We choose tools based on the required editing experience, feature depth, and future scalability rather than forcing every project into the same template.",
    "A strong technical setup keeps content manageable for your team while preserving speed, security, and room for future feature development.",
    "The right stack depends on how often you update content, how complex your user flow is, and what kind of integrations your sales process requires.",
]

SEO_VARIANTS = [
    "Search readiness is built in from the start through sensible headings, crawlable structure, internal-link opportunities, metadata support, and pages written for real user intent.",
    "SEO-friendly development is not about stuffing keywords into a page. It is about making the site understandable to both search engines and human visitors.",
    "Technical SEO basics matter because they support visibility over time: good page structure, strong content sections, clean URLs, mobile usability, and fast loading behavior.",
    "We build pages that support search performance through structured content, clear service relevance, and conversion-focused messaging instead of vague filler copy.",
    "A website that is easy to navigate, easy to index, and easy to understand usually performs better than one that looks modern but says very little.",
]

SUPPORT_VARIANTS = [
    "After launch, many businesses still need help with updates, landing pages, new service sections, performance improvements, and ongoing maintenance. We support that growth stage too.",
    "Launching the website is only one milestone. Ongoing refinement, testing, content expansion, and technical upkeep often make the biggest long-term difference.",
    "We also help with post-launch support so your site does not become outdated once the first version goes live.",
    "A reliable maintenance workflow protects the value of the website by keeping content current, forms working, plugins updated, and priorities aligned with the business.",
    "For teams without in-house developers, ongoing support can be the difference between a site that stagnates and one that keeps generating value month after month.",
]

CTA_VARIANTS = [
    "If you need a website development company in {city}, {state_label} that can combine design quality, practical development, and conversion-focused thinking, EverythingEasy is ready to help. We can plan a new build, redesign an underperforming site, or create landing pages that support your next growth phase.",
    "If your current website is slow, unclear, outdated, or simply not producing enough leads, we can help you rebuild it into a stronger sales asset for your business in {city}. A focused strategy call is usually the best place to start.",
    "Businesses in {city} that want a cleaner digital presence, better enquiry flow, and a more dependable website experience can work with EverythingEasy on strategy, design, development, and ongoing support.",
    "Whether you need a custom business website, a conversion-focused redesign, or scalable landing pages for long-term SEO growth in {city}, our team can help you move from idea to launch with a clear process.",
    "A better website should make selling easier, not harder. If you want a site that feels more credible and performs more consistently for your business in {city}, we would be glad to scope the next step with you.",
]

PROCESS_VARIANTS = [
    "Our process normally starts with discovery and page planning, followed by wireframing, interface design, development, content integration, QA, launch preparation, and post-launch refinement.",
    "We keep the workflow structured: understand the offer, map the pages, define user actions, design for clarity, develop for responsiveness, test carefully, and then iterate based on feedback and performance.",
    "A successful project usually follows a simple path: strategy first, design with purpose, development with discipline, content with intent, and testing before launch.",
    "The delivery process is built to reduce confusion. We align on goals early, define scope clearly, develop the right templates, review content flow, and test the final build before it goes live.",
    "Clear execution matters as much as good ideas. That is why we focus on page architecture, messaging, design consistency, development quality, and launch readiness in a predictable sequence.",
]

INDUSTRY_BUNDLES = [
    "service businesses, healthcare providers, consultants, and local professional firms",
    "contractors, home service companies, legal teams, and growing local brands",
    "retail businesses, ecommerce operators, hospitality brands, and appointment-based companies",
    "B2B service providers, startups, education brands, and multi-location businesses",
    "coaches, agencies, logistics companies, and specialist service providers",
    "real estate teams, clinics, manufacturers, and regional sales organizations",
]

FEATURE_BUNDLES = [
    ["Custom service pages", "Mobile-responsive layouts", "Clear enquiry forms", "Conversion-focused landing pages", "Strong call-to-action placement"],
    ["WordPress development", "SEO-friendly page structure", "High-trust homepage sections", "Lead-generation forms", "Website redesign support"],
    ["Laravel-based custom features", "Lightweight front-end performance", "Service-area page systems", "CRM-ready enquiry flows", "Scalable admin-friendly content"],
    ["Ecommerce-ready architecture", "Product or service funnels", "Fast page templates", "Modern UI sections", "Maintenance-ready development"],
    ["Small business website builds", "Custom coding where needed", "Structured internal navigation", "Content-rich landing pages", "Analytics-friendly layouts"],
]

FAQ_QUESTION_VARIANTS = [
    [
        "How much does a business website cost in {city}?",
        "How long does website development usually take?",
        "Can EverythingEasy redesign an existing website?",
        "Do you build SEO-friendly websites for businesses in {city}?",
    ],
    [
        "What is included in website development for businesses in {city}?",
        "Do you work with small businesses and growing brands?",
        "Can you build custom functionality instead of using a generic template?",
        "Do you provide maintenance after the website goes live?",
    ],
    [
        "Can you create landing pages for lead generation in {city}?",
        "Will my website work properly on mobile devices?",
        "Can you help with WordPress or Laravel development?",
        "What happens after the website is launched?",
    ],
]


@dataclass
class LocationRow:
    id: int
    location_name: str
    city_name: str
    state_code: str
    state_label: str
    slug: str
    meta_title: str
    h1_title: str


def sql_escape(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "''")


def load_rows() -> list[LocationRow]:
    text = SOURCE_SQL.read_text(encoding="utf-8")
    rows: list[LocationRow] = []

    for line in text.splitlines():
        if not line.startswith("("):
            continue

        body = line.rstrip(",;")[1:-1]
        reader = csv.reader(
            StringIO(body),
            delimiter=",",
            quotechar="'",
            escapechar="\\",
            doublequote=False,
            skipinitialspace=True,
        )
        values = next(reader)
        row = dict(zip(FIELD_ORDER, values))
        rows.append(
            LocationRow(
                id=int(row["id"]),
                location_name=normalize_value(row["location_name"]),
                city_name=normalize_value(row["city_name"]),
                state_code=normalize_value(row["state"]),
                state_label=normalize_state_label(normalize_value(row["country"]), normalize_value(row["state"])),
                slug=normalize_value(row["slug"]),
                meta_title=normalize_value(row["meta_title"]),
                h1_title=normalize_value(row["h1_title"]),
            )
        )

    return rows


def normalize_value(value: str) -> str:
    if value == "NULL":
        return ""
    return value


def normalize_state_label(country_field: str, state_code: str) -> str:
    if country_field:
        return country_field

    fallback = {
        "AK": "Alaska",
        "AL": "Alabama",
        "AR": "Arkansas",
        "AZ": "Arizona",
        "CA": "California",
        "CO": "Colorado",
        "CT": "Connecticut",
        "DC": "District of Columbia",
        "DE": "Delaware",
        "FL": "Florida",
        "GA": "Georgia",
        "HI": "Hawaii",
        "IA": "Iowa",
        "ID": "Idaho",
        "IL": "Illinois",
        "IN": "Indiana",
        "KS": "Kansas",
        "KY": "Kentucky",
        "LA": "Louisiana",
        "MA": "Massachusetts",
        "MD": "Maryland",
        "ME": "Maine",
        "MI": "Michigan",
        "MN": "Minnesota",
        "MO": "Missouri",
        "MS": "Mississippi",
        "MT": "Montana",
        "NC": "North Carolina",
        "ND": "North Dakota",
        "NE": "Nebraska",
        "NH": "New Hampshire",
        "NJ": "New Jersey",
        "NM": "New Mexico",
        "NV": "Nevada",
        "NY": "New York",
        "OH": "Ohio",
        "OK": "Oklahoma",
        "OR": "Oregon",
        "PA": "Pennsylvania",
        "PR": "Puerto Rico",
        "RI": "Rhode Island",
        "SC": "South Carolina",
        "SD": "South Dakota",
        "TN": "Tennessee",
        "TX": "Texas",
        "UT": "Utah",
        "VA": "Virginia",
        "VT": "Vermont",
        "WA": "Washington",
        "WI": "Wisconsin",
        "WV": "West Virginia",
        "WY": "Wyoming",
    }
    return fallback.get(state_code, state_code)


def detect_region(state_code: str) -> str:
    for region, states in REGION_MAP.items():
        if state_code in states:
            return region
    return "United States"


def seeded_index(row: LocationRow, size: int, salt: str) -> int:
    digest = hashlib.sha256(f"{row.id}:{row.slug}:{salt}".encode("utf-8")).hexdigest()
    return int(digest[:8], 16) % size


def truncate_meta(text: str, limit: int = 158) -> str:
    if len(text) <= limit:
        return text
    clipped = text[:limit].rsplit(" ", 1)[0].rstrip(",.;:- ")
    return clipped + "."


def feature_list(row: LocationRow) -> list[str]:
    return FEATURE_BUNDLES[seeded_index(row, len(FEATURE_BUNDLES), "features")]


def build_meta_description(row: LocationRow) -> str:
    templates = [
        "EverythingEasy provides website development in {city}, {state_label} for businesses that need a fast, mobile-friendly, SEO-ready site built to generate enquiries.",
        "Need website development in {city}, {state_label}? We build responsive business websites, landing pages, and redesigns that improve trust, visibility, and conversions.",
        "Website development company in {city}, {state_label} delivering responsive design, custom builds, and SEO-friendly pages for businesses ready to grow online.",
        "EverythingEasy creates professional websites for businesses in {city}, {state_label}, combining clear design, clean development, and stronger lead-generation paths.",
    ]
    template = templates[seeded_index(row, len(templates), "meta-description")]
    return truncate_meta(template.format(city=row.city_name, state_label=row.state_label))


def build_meta_keywords(row: LocationRow) -> str:
    phrases = [
        f"website development company in {row.city_name}",
        f"web design {row.city_name}",
        f"custom website development {row.city_name}",
        f"WordPress development {row.city_name}",
        f"ecommerce website development {row.city_name}",
        f"website redesign {row.city_name}",
        f"small business website development {row.state_label}",
    ]
    return ", ".join(phrases)


def build_short_description(row: LocationRow) -> str:
    options = [
        "EverythingEasy builds responsive business websites for companies in {city}, {state_label} that need better branding, stronger lead generation, and an easier customer journey online.",
        "We create fast, conversion-focused websites for businesses in {city}, {state_label}, combining modern design, clean development, and SEO-friendly page structure.",
        "From custom websites to redesigns and landing pages, EverythingEasy helps businesses in {city}, {state_label} launch a more effective digital presence.",
    ]
    return options[seeded_index(row, len(options), "short-description")].format(
        city=row.city_name,
        state_label=row.state_label,
    )


def build_page_title(row: LocationRow) -> str:
    if row.meta_title:
        return f"{row.meta_title} | EverythingEasy"
    return f"Website Development Company in {row.city_name} | EverythingEasy"


def build_og_title(row: LocationRow) -> str:
    return row.meta_title or f"Website Development Company in {row.city_name}"


def build_og_description(row: LocationRow) -> str:
    templates = [
        "Professional website development services in {city}, {state_label} for businesses that need better performance, clearer messaging, and stronger lead generation.",
        "Responsive web design and development in {city}, {state_label} from EverythingEasy, built to improve credibility, enquiries, and long-term growth.",
        "EverythingEasy helps businesses in {city}, {state_label} launch modern, SEO-friendly websites designed for conversions and easier customer action.",
    ]
    return truncate_meta(
        templates[seeded_index(row, len(templates), "og-description")].format(
            city=row.city_name,
            state_label=row.state_label,
        ),
        limit=180,
    )


def build_canonical_url(row: LocationRow) -> str:
    return f"{CANONICAL_PREFIX}/{row.slug}"


def build_area_served(row: LocationRow) -> str:
    nation = "Puerto Rico" if row.state_code == "PR" else "United States"
    return f"{row.city_name}, {row.state_label}, {nation}"


def build_image_alt(row: LocationRow) -> str:
    return f"Website development services in {row.city_name}, {row.state_label}"


def build_schema_json(row: LocationRow, meta_description: str) -> str:
    nation = "Puerto Rico" if row.state_code == "PR" else "United States"
    schema = {
        "@context": "https://schema.org",
        "@type": "Service",
        "name": build_og_title(row),
        "serviceType": "Website Development",
        "description": meta_description,
        "url": build_canonical_url(row),
        "areaServed": {
            "@type": "City",
            "name": row.city_name,
            "containedInPlace": {
                "@type": "State",
                "name": row.state_label,
                "addressCountry": nation,
            },
        },
        "provider": {
            "@type": "Organization",
            "name": "EverythingEasy",
            "url": SITE_URL,
        },
        "image": OG_IMAGE,
    }
    return json.dumps(schema, ensure_ascii=False, separators=(",", ":"))


def build_faq_json(row: LocationRow) -> str:
    question_set = FAQ_QUESTION_VARIANTS[seeded_index(row, len(FAQ_QUESTION_VARIANTS), "faq-questions")]
    answers = [
        "Website pricing depends on the number of pages, design depth, content needs, integrations, and custom functionality. We usually recommend defining scope first so the build matches your sales goals instead of forcing you into a generic package.",
        "Timelines vary by scope, but most business websites move through planning, design, development, testing, and launch in a structured sequence. Simpler sites can move faster, while custom workflows or larger content builds naturally take longer.",
        "Yes. We regularly improve existing websites by upgrading design quality, page structure, content clarity, mobile responsiveness, loading speed, and conversion paths instead of always starting from zero.",
        "Yes. We build websites with strong structure, clean content sections, mobile usability, and metadata support so the site is easier to understand for both search engines and real visitors.",
        "Yes. We work with small businesses, local service providers, growing brands, and companies that need a dependable partner for both launch work and long-term website improvements.",
        "Yes. If your project needs custom booking flows, CRM integration, advanced forms, or a tailored admin experience, we can shape the development approach around those requirements.",
        "We can support WordPress, custom-coded websites, Laravel development, and related growth work depending on the editing experience and technical flexibility your team needs.",
        "Post-launch support can include content updates, landing pages, bug fixes, feature improvements, maintenance, and ongoing performance refinement as your business grows.",
    ]
    faq_items = []
    answer_offset = seeded_index(row, len(answers), "faq-answers")
    for idx, question_template in enumerate(question_set):
        faq_items.append(
            {
                "question": question_template.format(city=row.city_name),
                "answer": answers[(answer_offset + idx) % len(answers)],
            }
        )
    return json.dumps(faq_items, ensure_ascii=False, separators=(",", ":"))


def build_content(row: LocationRow, meta_description: str) -> str:
    region = detect_region(row.state_code)
    features = feature_list(row)
    opening = OPENING_VARIANTS[seeded_index(row, len(OPENING_VARIANTS), "opening")]
    market = MARKET_VARIANTS[seeded_index(row, len(MARKET_VARIANTS), "market")].format(city=row.city_name)
    service = SERVICE_VARIANTS[seeded_index(row, len(SERVICE_VARIANTS), "service")]
    design = DESIGN_VARIANTS[seeded_index(row, len(DESIGN_VARIANTS), "design")]
    development = DEVELOPMENT_VARIANTS[seeded_index(row, len(DEVELOPMENT_VARIANTS), "development")]
    stack = STACK_VARIANTS[seeded_index(row, len(STACK_VARIANTS), "stack")]
    seo = SEO_VARIANTS[seeded_index(row, len(SEO_VARIANTS), "seo")]
    support = SUPPORT_VARIANTS[seeded_index(row, len(SUPPORT_VARIANTS), "support")]
    cta = CTA_VARIANTS[seeded_index(row, len(CTA_VARIANTS), "cta")].format(
        city=row.city_name,
        state_label=row.state_label,
    )
    process = PROCESS_VARIANTS[seeded_index(row, len(PROCESS_VARIANTS), "process")]
    industries = INDUSTRY_BUNDLES[seeded_index(row, len(INDUSTRY_BUNDLES), "industries")]

    feature_html = "".join(f"<li>{item} built to support usability and enquiries.</li>" for item in features)

    sections = [
        (
            f"<h2>Website Development Services in {row.city_name}, {row.state_label}</h2>"
            f"<p>{opening} {market} {service} If you are looking for a website development company in {row.city_name}, {row.state_label}, the objective should be simple: build a site that explains your offer clearly, creates trust quickly, and makes it easier for people to contact your team. Our work for businesses in {row.city_name} is guided by that commercial goal from the first planning conversation through launch.</p>"
            f"<p>{design} In practical terms, that means cleaner messaging, stronger section flow, better use of proof, and more obvious next steps for visitors who are ready to enquire. A website should not make people guess what your company does. It should reduce uncertainty and move them toward action with confidence.</p>"
        ),
        (
            f"<h2>What We Build for Businesses in {row.city_name}</h2>"
            f"<p>{development} We tailor the build to the business model, the sales cycle, and the kind of user journey the website needs to support. Some clients need a compact lead-generation website. Others need detailed service pages, local landing pages, ecommerce capability, or custom web functionality that fits into day-to-day operations.</p>"
            f"<p>Typical projects for clients in {row.city_name} can include websites for {industries}. The exact mix varies, but the principle stays the same: create a better online experience that helps prospects understand the offer faster and trust the business sooner.</p>"
            f"<ul>{feature_html}</ul>"
        ),
        (
            f"<h2>Design, UX, and Conversion Strategy</h2>"
            f"<p>A high-performing website is shaped by user experience decisions as much as by visual design. The page has to answer the questions customers naturally ask: What do you offer? Why should I trust you? What happens next? How do I get started? When those answers are buried, vague, or inconsistent, conversion rates suffer even if traffic is decent.</p>"
            f"<p>That is why we focus on content hierarchy, persuasive section structure, mobile readability, and strong calls to action throughout the site. For businesses in {row.city_name}, this often means simplifying the navigation, reducing clutter, improving the homepage story, and making service pages more specific and easier to scan. Better UX usually leads to better lead quality because visitors reach out with a clearer understanding of what they want.</p>"
        ),
        (
            f"<h2>SEO-Friendly Website Development</h2>"
            f"<p>{seo} The goal is to give each key page a clear purpose, a readable structure, and content that supports search visibility without sounding robotic. If you want to rank for website development services in {row.city_name} or any other commercial service terms connected to your business, the page needs to be relevant, useful, and technically sound.</p>"
            f"<p>We treat SEO as part of the build process rather than an afterthought. Metadata, content sections, internal linking opportunities, and URL structure all become easier to manage when they are considered early. That approach helps protect the long-term value of the website and makes future content expansion much easier.</p>"
        ),
        (
            f"<h2>WordPress, Laravel, Ecommerce, and Custom Builds</h2>"
            f"<p>{stack} We do not push one platform for every client because different businesses need different levels of flexibility. A content-led business may benefit from WordPress. A company with more custom logic may need Laravel or a more tailored build. A product-focused brand may need ecommerce architecture that prioritizes product discovery, conversion flow, and easy administration.</p>"
            f"<p>Choosing the right development path at the start matters because it affects content management, speed, maintenance, and future feature growth. Our role is to guide that decision in a practical way so the final website matches both current needs and realistic next steps for the business.</p>"
        ),
        (
            f"<h2>Our Development Process</h2>"
            f"<p>{process} That structure helps keep the project moving while still leaving room for feedback and refinement. It also means decisions are made in the right order. Strategy comes before styling. Page purpose comes before design polish. Content flow is tested before the site goes live.</p>"
            f"<p>For clients in {row.city_name}, this disciplined process is often what turns a broad idea into a launchable website. Instead of collecting disconnected design preferences, we focus on business goals, user needs, and the pages that actually support enquiries, bookings, or sales.</p>"
        ),
        (
            f"<h2>Why Businesses Choose EverythingEasy</h2>"
            f"<p>Many companies want more than a developer who can place sections on a page. They need a partner who can think about positioning, trust, conversion, speed, maintainability, and growth together. That is where our approach is valuable. We combine business thinking with practical web delivery so the final result is easier to use and easier to grow.</p>"
            f"<p>For organizations in {row.city_name}, that can mean a first serious website launch, a redesign of an outdated site, or an expansion project with new landing pages and service areas. Whatever the starting point, the aim is the same: a website that presents the brand professionally and contributes to measurable business progress over time. This is especially important for companies serving the broader {region} region, where competition can range from highly established brands to lean local operators, all competing for attention online.</p>"
        ),
        (
            f"<h2>Ongoing Website Support and Growth</h2>"
            f"<p>{support} A website should be able to evolve as the company evolves. New services, updated offers, seasonal campaigns, content improvements, and design refreshes are all easier when the original build is structured well. That is another reason we emphasize clean foundations instead of one-off page assembly.</p>"
            f"<p>Whether you need occasional support or a longer-term development relationship, we can help keep the website aligned with the goals that matter most: credibility, usability, search visibility, and conversion performance.</p>"
        ),
        (
            f"<h2>Talk to a Website Development Company in {row.city_name}</h2>"
            f"<p>{cta}</p>"
            f"<p>{meta_description} That positioning makes this page a strong starting point if you are comparing providers and want a website partner that values both technical quality and business results.</p>"
        ),
    ]

    content = "".join(sections)
    if len(content.split()) < 1000:
        content += (
            f"<h2>Built for Real Business Goals</h2><p>Every website project in {row.city_name} should be connected to a real commercial purpose. That may be generating more qualified leads, improving search visibility, presenting services more clearly, supporting a sales team, or giving existing customers a smoother digital experience. We keep those outcomes visible throughout the project so the final website does not become another generic template that looks acceptable but adds very little business value. By combining clear messaging, reliable development, and structured content, EverythingEasy helps businesses in {row.city_name}, {row.state_label} launch websites that are easier to manage, easier to trust, and easier to grow over time.</p>"
        )
    return content


def build_update_statement(row: LocationRow) -> str:
    meta_description = build_meta_description(row)
    values = {
        "meta_description": meta_description,
        "meta_keyword": build_meta_keywords(row),
        "page_title": build_page_title(row),
        "short_description": build_short_description(row),
        "content": build_content(row, meta_description),
        "og_title": build_og_title(row),
        "og_description": build_og_description(row),
        "og_image": OG_IMAGE,
        "canonical_url": build_canonical_url(row),
        "schema_type": "Service",
        "schema_json": build_schema_json(row, meta_description),
        "faq_json": build_faq_json(row),
        "area_served": build_area_served(row),
        "image_alt": build_image_alt(row),
    }

    assignments = []
    for field in IMPORTANT_FIELDS:
        escaped = sql_escape(values[field])
        assignments.append(
            f"`{field}` = IF(`{field}` IS NULL OR TRIM(`{field}`) = '', '{escaped}', `{field}`)"
        )

    return (
        "UPDATE `other_country_locations`\nSET\n  "
        + ",\n  ".join(assignments)
        + f"\nWHERE `id` = {row.id};\n"
    )


def write_audit(rows: list[LocationRow]) -> None:
    unique_state_codes = sorted({row.state_code for row in rows})
    lines = [
        "# Other Country Locations SEO Audit",
        "",
        f"- Source file: `{SOURCE_SQL.name}`",
        "- Audit date: 2026-08-28",
        "- Table count: 1",
        "- Table name: `other_country_locations`",
        f"- Column count: {len(FIELD_ORDER)}",
        f"- Record count: {len(rows)}",
        f"- Unique state or territory codes: {len(unique_state_codes)}",
        "- Existing strong fields: `id`, `location_name`, `city_name`, `state`, `country`, `slug`, `meta_title`, `h1_title`, `robots`, `status`, timestamps, coordinates where present",
        "- Important SEO/content fields currently empty across the dump: `meta_description`, `meta_keyword`, `page_title`, `short_description`, `content`, `og_title`, `og_description`, `og_image`, `canonical_url`, `schema_type`, `schema_json`, `faq_json`, `area_served`, `image_alt`",
        "- Existing content quality note: the `country` column is populated with full state or territory names and is useful as a human-readable region label in this dump",
        "- Preservation rule used in generated SQL: each update uses `IF(column IS NULL OR TRIM(column) = '', new_value, column)` so existing non-empty SEO content is never overwritten",
        "",
        "## Columns",
        "",
        ", ".join(f"`{column}`" for column in FIELD_ORDER),
    ]
    AUDIT_FILE.write_text("\n".join(lines) + "\n", encoding="utf-8")


def batched(items: list[LocationRow], size: int) -> Iterable[list[LocationRow]]:
    for start in range(0, len(items), size):
        yield items[start:start + size]


def write_batches(rows: list[LocationRow]) -> None:
    OUTPUT_DIR.mkdir(exist_ok=True)
    total_batches = math.ceil(len(rows) / BATCH_SIZE)
    combined_sections = [
        "-- Combined SEO content update import for other_country_locations",
        f"-- Generated on 2026-08-28 from {SOURCE_SQL.name}",
        "",
    ]
    manifest_lines = [
        "# Other Country Locations SEO Batch Manifest",
        "",
        f"- Source dump: `{SOURCE_SQL.name}`",
        f"- Output directory: `{OUTPUT_DIR}`",
        f"- Combined import file: `{COMBINED_FILE.name}`",
        f"- Batch size: {BATCH_SIZE}",
        f"- Total records covered: {len(rows)}",
        f"- Total batch files: {total_batches}",
        "",
    ]

    for index, batch_rows in enumerate(batched(rows, BATCH_SIZE), start=1):
        file_name = f"other_country_locations_seo_batch_{index:03d}.sql"
        file_path = OUTPUT_DIR / file_name
        header = [
            "-- SEO content update batch for other_country_locations",
            f"-- Batch {index} of {total_batches}",
            f"-- Covers record IDs {batch_rows[0].id} to {batch_rows[-1].id}",
            "START TRANSACTION;",
            "",
        ]
        statements = [build_update_statement(row) for row in batch_rows]
        footer = ["COMMIT;", ""]
        file_path.write_text("\n".join(header + statements + footer), encoding="utf-8")
        combined_sections.extend(header + statements + footer)
        manifest_lines.append(
            f"- `{file_name}`: {len(batch_rows)} records, IDs {batch_rows[0].id}-{batch_rows[-1].id}"
        )

    (OUTPUT_DIR / "manifest.md").write_text("\n".join(manifest_lines) + "\n", encoding="utf-8")
    COMBINED_FILE.write_text("\n".join(combined_sections), encoding="utf-8")


def main() -> None:
    rows = load_rows()
    write_audit(rows)
    write_batches(rows)
    print(f"Audit written to {AUDIT_FILE}")
    print(f"Batch files written to {OUTPUT_DIR}")
    print(f"Combined file written to {COMBINED_FILE}")
    print(f"Total records processed: {len(rows)}")


if __name__ == "__main__":
    main()
