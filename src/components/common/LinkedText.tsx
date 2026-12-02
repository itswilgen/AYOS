import { Fragment } from 'react'

/** Web addresses inside plain text. Anything else (blob:http…, javascript:, data:) is never a link. */
const WEB_LINK = /(?<![\w:])https?:\/\/[^\s<>"']+/gi

/** "https://forms.gle/abc." ends a sentence: the full stop isn't part of the address. */
function splitAddress(match: string): { address: string; rest: string } | null {
  const address = match.replace(/[.,;:!?)\]}]+$/, '')
  try {
    return new URL(address).hostname ? { address, rest: match.slice(address.length) } : null
  } catch {
    return null
  }
}

/** Plain text with its http(s) links clickable, each in a new tab that can't reach back into AYOS. */
export default function LinkedText({ text }: { text: string }) {
  const parts: { text: string; href?: string }[] = []
  let end = 0
  for (const match of text.matchAll(WEB_LINK)) {
    const link = splitAddress(match[0])
    if (!link) continue
    parts.push({ text: text.slice(end, match.index) }, { text: link.address, href: link.address })
    end = match.index + link.address.length
  }
  parts.push({ text: text.slice(end) })

  return <>{parts.map((part, index) => part.href
    ? <a key={index} className="linked-text" href={part.href} target="_blank" rel="noopener noreferrer">{part.text}</a>
    : <Fragment key={index}>{part.text}</Fragment>)}</>
}
