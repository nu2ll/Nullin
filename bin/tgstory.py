import asyncio
import json
import os
import sys

from telethon import TelegramClient, errors, functions, types, utils
from telethon.sessions import StringSession


def emit(obj):
    print(json.dumps(obj, ensure_ascii=False), flush=True)


def video_info(media):
    doc = getattr(media, 'document', None)
    if doc is None:
        return 0, 0, 0
    for attr in doc.attributes:
        if isinstance(attr, types.DocumentAttributeVideo):
            return int(attr.w or 0), int(attr.h or 0), int(round(attr.duration or 0))
    return 0, 0, 0


def media_kind(media):
    if isinstance(media, types.MessageMediaPhoto):
        return 'photo'
    doc = getattr(media, 'document', None)
    if doc is not None and str(getattr(doc, 'mime_type', '')).startswith('video/'):
        return 'video'
    return ''


async def main():
    job = json.loads(os.environ['NL_JOB'])
    client = TelegramClient(StringSession(job['session']), int(job['api_id']), job['api_hash'],
                            connection_retries=3, request_retries=3, flood_sleep_threshold=0)
    await client.connect()
    try:
        if not await client.is_user_authorized():
            emit({'ok': False, 'error': 'session'})
            return
        try:
            peer = await client.get_input_entity(job['user'])
        except (errors.UsernameNotOccupiedError, errors.UsernameInvalidError, ValueError):
            emit({'ok': False, 'error': 'user'})
            return
        res = await client(functions.stories.GetStoriesByIDRequest(peer=peer, id=[int(job['id'])]))
        story = next((s for s in res.stories if isinstance(s, types.StoryItem)), None)
        if story is None or story.media is None:
            emit({'ok': False, 'error': 'gone'})
            return
        kind = media_kind(story.media)
        if kind == '':
            emit({'ok': False, 'error': 'gone'})
            return
        path = await client.download_media(story.media, file=os.path.join(job['dir'], 'story'))
        if not path or not os.path.isfile(path):
            emit({'ok': False, 'error': 'fail'})
            return
        try:
            owner = await client.get_entity(peer)
            name = utils.get_display_name(owner)
        except Exception:
            name = ''
        width, height, duration = video_info(story.media)
        emit({
            'ok': True,
            'file': path,
            'kind': kind,
            'caption': story.caption or '',
            'name': name,
            'width': width,
            'height': height,
            'duration': duration,
        })
    except errors.FloodWaitError:
        emit({'ok': False, 'error': 'rate'})
    except (errors.AuthKeyError, errors.AuthKeyUnregisteredError, errors.SessionRevokedError, errors.UserDeactivatedError):
        emit({'ok': False, 'error': 'session'})
    except Exception as e:
        print(repr(e), file=sys.stderr)
        emit({'ok': False, 'error': 'fail'})
    finally:
        await client.disconnect()


asyncio.run(main())
