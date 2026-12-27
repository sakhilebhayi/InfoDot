---
key: how-to-use-open-source-code-safely-in-my-product
question: What should I check before using open-source code in my software product?
topics: Legal and compliance | Technology and tools
audience: running
level: experienced
jurisdiction: General
specialist_review: yes
processes: launching-a-new-product-or-service | checking-quality-before-work-goes-out
platforms: Dot.Sheet
solutions: choosing-business-software
related: who-owns-code-written-by-a-freelance-developer | can-i-use-photos-music-or-fonts-i-found-online | who-owns-a-logo-or-website-i-paid-someone-to-make
---
You or your developers want to build your app or software with ready-made open-source libraries, and you need to know what you are agreeing to and what could cause trouble when you sell the product.

## Answer
In short
Open-source code is still owned by its authors and comes with a licence, and you must follow that licence. Before using a component, check which licence it has, what that licence requires when you share or sell your product, and whether the project is maintained. Keep a list of every component and its licence, because customers, investors and buyers will ask for it.

Code you find online without any licence is not open source. Copyright protects code automatically in most countries, so without a licence you have no clear permission to use it. Open-source licences grant that permission on conditions. The Open Source Initiative publishes the Open Source Definition and a list of licences it has approved, which is a reasonable first check that a licence really is open source.

Licences fall into three broad groups:
- Permissive licences let you use, change and include the code in a closed product, usually on condition that you keep the copyright and licence notices and do not claim the authors promise anything.
- Copyleft licences require that if you distribute the software, or a modified version of it, you pass on the same freedoms, including the source code, under the same licence. The GNU Project, which wrote the best-known copyleft licences, explains this as making changed and extended versions open as well.
- Network copyleft licences extend that duty to software people use over a network. The GNU Project says its network licence lets users who interact with the software over a network receive its source code. This matters if you sell an online service rather than software customers install.

Some licences sit between these, covering only changes to the component itself. The exact conditions depend on the licence and its version, and on how your code connects to the component, so this is where legal advice is most useful.

Licences are not the only risk. An unmaintained component may have known security weaknesses, and every component brings in others it depends on, each with its own licence. A software bill of materials, a list of all the components in a product, is the usual way to keep track. The US Cybersecurity and Infrastructure Security Agency describes it as a list of ingredients.

What to do
1. Make a list of every open-source component in your product and its version, licence and source, for example in a Dot.Sheet spreadsheet.
2. Check each licence is a recognised open-source licence, and read what it requires when you distribute or host the product.
3. Flag any copyleft or network copyleft component and get advice before it goes into a product you sell.
4. Keep the copyright and licence notices that the licences require, for example in an about screen or a notices file.
5. Check that each component is still maintained and has no known security problems.
6. Write a short rule for your developers on which licence types they may use without asking.
7. Update the list with every release.

Mistakes to avoid
- Copying code from a forum or code store that has no licence.
- Mixing a copyleft component into a closed product without checking.
- Deleting licence notices to tidy the code.
- Forgetting the components your components depend on.

Next step
Today, ask your developer for a list of the open-source components in your product and their licences.

The rules on copyright and licences differ by country. For a product you sell, have the licence list reviewed by a lawyer who works on software.

## Sources
Open Source Initiative, The Open Source Definition: https://opensource.org/osd
Open Source Initiative, Licenses: https://opensource.org/licenses
GNU Project, What is Copyleft: https://www.gnu.org/licenses/copyleft.en.html
GNU Project, Various licenses and comments about them: https://www.gnu.org/licenses/license-list.en.html
Cybersecurity and Infrastructure Security Agency (CISA), Software Bill of Materials: https://www.cisa.gov/sbom
Last reviewed: 2026-12-13
