import { usePrivateFile } from '../../lib/files/usePrivateFile'
import './private-photo.css'

type Props = { src: string; alt: string; className?: string; label?: string; lazy?: boolean }

/** A private photo (customer request, chat) as a thumbnail; a tap opens it full size through the signed-in session. */
export default function PrivatePhoto({ src, alt, className = '', label, lazy }: Props) {
  const { busy, error, open } = usePrivateFile()

  return <>
    <button type="button" className={`private-photo ${className}`.trim()} disabled={busy} aria-label={`Open photo: ${alt}`} onClick={() => void open(src, 'photo')}>
      <img src={src} alt="" loading={lazy ? 'lazy' : undefined} />
      {label && <span>{busy ? 'Opening…' : label}</span>}
    </button>
    {error && <small className="private-photo-error" role="alert">{error}</small>}
  </>
}
