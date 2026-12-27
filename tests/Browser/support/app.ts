import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { appEnv, browserRoot, dataDir, logFile, repoRoot, runFile } from './env';

/** Run one artisan command against the scratch database and return what it printed. */
export function artisan(args: string[], extraEnv: Record<string, string> = {}): string {
    try {
        return execFileSync('php', ['artisan', ...args], {
            cwd: repoRoot,
            env: { ...appEnv(), ...extraEnv },
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'pipe'],
            maxBuffer: 32 * 1024 * 1024,
        });
    } catch (error: any) {
        // execFileSync throws on any non-zero exit with only "Command failed" and stderr in its message, but artisan and
        // tinker print the PHP error on stdout. Keep both, so the failure says what went wrong and op() can see a lock.
        const output = `${error?.stdout ?? ''}${error?.stderr ?? ''}`.trim();
        throw Object.assign(new Error(`php artisan ${args[0]} failed (exit ${error?.status ?? '?'}): ${output || error?.message}`), { output });
    }
}

/** What global-setup generated for this run: the password every test account uses, and a tag that keeps names unique. */
export function run(): { password: string; tag: string; totp: string } {
    return JSON.parse(fs.readFileSync(runFile, 'utf8'));
}

/** One operation of support/e2e.php (make a person, make a business, read rows back). */
export function op<T = any>(operation: Record<string, unknown>): T {
    // The browser run's processes share one SQLite file. A transaction that read first and then needs the write lock while
    // another process holds it fails at once with "database is locked" (SQLite does not wait in that case, whatever the busy
    // timeout). The operation was rolled back whole, so it is safe to run again after a short pause.
    // A PHP exception makes tinker exit 1, so artisan() throws: read its output here, or the retry below never runs.
    for (let attempt = 1; ; attempt++) {
        let out: string;
        try {
            out = artisan(['tinker', `--execute=require base_path('tests/Browser/support/e2e.php');`], {
                E2E_OP: JSON.stringify(operation),
                E2E_PASSWORD: fs.existsSync(runFile) ? run().password : '',
                E2E_TOTP: fs.existsSync(runFile) ? run().totp ?? '' : '',
            });
        } catch (error: any) {
            out = error?.output ?? String(error?.message ?? error);
        }
        const line = out.split('\n').find((l) => l.startsWith('E2E_RESULT:'));
        if (line) {
            return JSON.parse(line.slice('E2E_RESULT:'.length));
        }
        if (attempt < 6 && /database is locked/i.test(out)) {
            Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 400 * attempt);
            continue;
        }
        throw new Error(`e2e.php gave no result for ${operation.op}: ${out}`);
    }
}

export function rows<T = Record<string, any>>(table: string, where: Record<string, unknown> = {}): T[] {
    return op<T[]>({ op: 'rows', table, where });
}

export type Person = { id: number; name: string; email: string };

let counter = 0;

/** A short tag that is different for every call in every worker, so parallel projects never share a name. */
export function unique(prefix = ''): string {
    counter += 1;
    const stamp = `${Date.now().toString(36)}${process.pid.toString(36)}${counter.toString(36)}`;

    return `${prefix}${stamp}`;
}

export function makeUser(name: string, options: { moderator?: boolean; platform_admin?: boolean } = {}): Person {
    const email = `${unique('e2e-')}@infodot.test`;

    return op<Person>({ op: 'make-user', name, email, moderator: options.moderator ?? false, platform_admin: options.platform_admin ?? false });
}

export type Business = { id: number; uuid: string; name: string };

export function makeBusiness(owner: Person, name: string, visibility: 'public' | 'members' | 'private', description: string | null = 'A business made for the browser tests.'): Business {
    return op<Business>({ op: 'make-business', owner: owner.email, name, visibility, description });
}

export function addMember(business: Business, person: Person, role = 'editor'): void {
    op({ op: 'add-member', team_id: business.id, email: person.email, role });
}

export function fixture(name: string): string {
    return path.join(dataDir, 'fixtures', name);
}

/** The verification link the app emailed to this address. */
export function verificationLink(email: string): string {
    return emailedLink(email, /https?:\/\/[^\s"'<>\]]+\/email\/verify\/\d+\/[a-f0-9]+\?[^\s"'<>\]]+/);
}

/** The link for choosing a new password that the app emailed to this address. */
export function resetLink(email: string): string {
    return emailedLink(email, /https?:\/\/[^\s"'<>\]]+\/reset-password\/[a-f0-9]{64}\?[^\s"'<>\]]+/);
}

/**
 * MAIL_MAILER=log writes the whole message to the log, so the test reads the newest message to the address and opens its
 * link, exactly as the person would from their inbox.
 */
function emailedLink(email: string, pattern: RegExp): string {
    const log = fs.readFileSync(logFile, 'utf8');
    const at = log.lastIndexOf(`To: ${email}`);
    if (at === -1) {
        throw new Error(`No mail to ${email} in ${path.relative(browserRoot, logFile)}`);
    }

    // The message body is quoted-printable: undo the soft line breaks and the =3D escapes before looking for the link.
    const message = log.slice(at, at + 20000).replace(/=\r?\n/g, '').replace(/=3D/g, '=').replace(/&amp;/g, '&');
    const match = message.match(pattern);
    if (!match) {
        throw new Error(`The mail to ${email} has no link of the expected kind`);
    }

    return match[0];
}
