{{-- The step list's add, move, remove and renumber behaviour, shared by the process form and the template review form. Used inside x-data="". --}}
{
              add() {
                  const tpl = this.$refs.blank.content.firstElementChild.cloneNode(true);
                  this.$refs.list.appendChild(tpl);
                  this.renumber();
                  tpl.querySelector('input[type=text]').focus();
              },
              move(row, by) {
                  const sib = by < 0 ? row.previousElementSibling : row.nextElementSibling;
                  if (! sib) return;
                  by < 0 ? row.parentNode.insertBefore(row, sib) : row.parentNode.insertBefore(sib, row);
                  this.renumber();
                  row.querySelector('[data-move=' + (by < 0 ? 'up' : 'down') + ']')?.focus();
              },
              drop(row) {
                  if (this.$refs.list.children.length < 2) return;
                  row.remove();
                  this.renumber();
              },
              renumber() {
                  [...this.$refs.list.children].forEach((row, i) => {
                      row.querySelector('[data-n]').textContent = String(i + 1).padStart(2, '0');
                      row.querySelectorAll('[name^=steps]').forEach(el => el.name = el.name.replace(/^steps\[\d+\]/, 'steps[' + i + ']'));
                      row.querySelectorAll('[id^=step-]').forEach(el => el.id = el.id.replace(/^step-\d+/, 'step-' + i));
                      row.querySelectorAll('[for^=step-]').forEach(el => el.htmlFor = el.htmlFor.replace(/^step-\d+/, 'step-' + i));
                  });
              },
          }