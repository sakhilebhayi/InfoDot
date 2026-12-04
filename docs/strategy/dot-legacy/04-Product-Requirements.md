# 04 Product requirements

All features are PROPOSED. Nothing here is built. Index: [00-README](00-README.md). Compliance limits: [07](07-Trust-Privacy-and-Compliance.md). Entities: [09](09-Technical-Architecture-Concept.md).

Roles used below: **Owner/Seller**, **Buyer** (individual or organisation), **Professional**, **Moderator** (InfoDot staff reviewing listings and verification), **Administrator**.

## 5.1 Succession readiness assessment
- **Purpose:** a preliminary self-assessment of how prepared a business is for ownership transfer. Not a valuation, audit, legal opinion or investment recommendation, and labelled so.
- **Users:** owners (also useful for family or employee succession).
- **Areas:** registration and ownership structure; financial records; revenue and profitability; debts and liabilities; customer concentration; supplier dependencies; employees and management structure; operational documentation; assets and equipment; contracts; intellectual property; licences and regulatory obligations; independence from the current owner; existing succession plan; potential family or employee successors; preferred exit timeline.
- **Outputs:** preliminary readiness score, strengths, risks and information gaps, recommended preparation actions, a succession preparation checklist, suggested professional support categories.
- **Dependencies:** InfoDot business profile; knowledge centre (5.9); professional directory (5.8).
- **Future:** guided preparation tasks in Dot.Tasks; optional AI-assisted gap spotting (clearly labelled).

## 5.2 Acquisition marketplace
- **Listing categories:** business for sale; business seeking a successor; seeking an investment partner; partial ownership; family succession; employee or management buyout; business assets; strategic acquisition.
- **Listing fields:** industry, location, years in operation, description, products or services, revenue range, profitability range (if disclosed), employee count, asking price or range, assets, customers and market, reason for sale, preferred transfer timeline, transition assistance offered, preferred buyer profile, whether professional support is required.
- **Rule:** sensitive financial or identifying information is not public by default.
- **Lifecycle:** draft, submitted, in review, approved/published, paused, under offer, withdrawn, closed. Moderation approves before publishing.

## 5.3 Confidential listings
Anonymous or coded listings; concealed business name and owner identity; generalised location where needed; financial information in ranges; restricted access to sensitive documents; buyer screening; confidentiality agreements; seller approval before more is released; document access expiry and revocation; access logging. A buyer never automatically receives the identity, financial records or sensitive operations of a listed business.

## 5.4 Buyer profiles and acquisition requirements
Fields: preferred industry and location, budget, desired size, revenue and profitability ranges, business experience, funding status, desired involvement, timeline, types of business, individual or organisation. Buyers may publish requirements so sellers can find them. Publishing is optional and the buyer controls what is public.

## 5.5 Seller profiles and succession requirements
Reason for selling; transfer timeline; preferred buyer type; openness to management, family or employee succession; interest in partial transfer; transition assistance available; need for professional support.

## 5.6 Matching
- **Inputs:** industry, location, budget, business size, financial requirements, buyer experience, seller preferences, timelines, business type, strategic fit.
- **Outputs:** suggested opportunities for buyers; suggested buyers for sellers; notifications of interest and enquiries; saved opportunities; match explanations; matching history.
- **Rule:** a match is a discovery aid. It is not proof of financial suitability and not independent verification of the business.
- **Design note (ASSUMPTION):** InfoDot already has explainable, rule-based recommendation (`PlatformRecommender`) and a SQL-ranked directory; the same explainable approach is preferred over opaque scoring.

## 5.7 Expressions of interest and communication
Buyers express interest; sellers review, accept or decline; buyers request more information; sellers approve disclosure; confidentiality steps; secure communication; status tracking.
Stages: 1 opportunity discovered, 2 interest submitted, 3 seller reviewing buyer, 4 interest accepted, 5 confidentiality initiated, 6 additional information authorised, 7 initial discussions, 8 due diligence, 9 negotiation, 10 agreement preparation, 11 transaction completed, 12 ownership transition, 13 post-acquisition support.
**Rule:** platform status tracking is not legal confirmation that a transaction has completed.

## 5.8 Professional support directory
Categories: succession advisers, M&A advisers, accountants, auditors, tax practitioners, attorneys, valuation specialists, financial consultants, mentors, restructuring specialists, due diligence providers.
Verification data: professional registration, qualifications, professional body membership, business registration, specialisation, location, contact details, verification status and date, supporting documents. **Never show an unverified professional as verified.** InfoDot's existing business verification (statuses pending, under review, verified, rejected, expired and more) is the pattern to reuse, to be confirmed in design.

## 5.9 Education and knowledge centre
Topics: preparing a business for sale; buying an existing business; how valuations work; assessing an opportunity; reading financial statements; due diligence; confidentiality agreements; family succession; employee ownership and management buyouts; ownership transfer considerations; transition planning; common acquisition risks; preparing for retirement. Each article separates general information from professional advice. Connects to InfoDot's solutions and library.

## 5.10 Secure transaction document room (FUTURE)
Documents: financial statements, management accounts, registration and tax records, asset registers, supplier and customer contracts, employment documents, IP, licences, due diligence reports, draft agreements.
Requirements: permission-controlled, document-level rights, secure storage and encryption, access history, download restrictions where feasible, expiry, revocation, version history, clear ownership. Not permission to expose documents to all marketplace users. Candidate home: Dot.Files (see [06](06-Ecosystem-Integration.md)).

## Cross-cutting requirements
Consent records, audit events for every disclosure, role-based permissions, POPIA-aligned handling, reporting and dispute escalation, mobile-responsive pages, accessibility as elsewhere in InfoDot.
