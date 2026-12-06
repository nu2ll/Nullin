import asyncio
import os

from telethon import TelegramClient
from telethon.sessions import StringSession


async def main():
    api_id = int(os.environ.get('API_ID') or input('API_ID: ').strip())
    api_hash = (os.environ.get('API_HASH') or input('API_HASH: ')).strip()
    client = TelegramClient(StringSession(), api_id, api_hash)
    await client.start()
    print(client.session.save())
    await client.disconnect()


asyncio.run(main())
