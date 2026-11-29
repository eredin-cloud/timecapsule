import json
import logging


logger = logging.getLogger()
logger.setLevel(logging.INFO)


def lambda_handler(event, context):
    for record in event["Records"]:
        review = json.loads(record["body"])
        text = review.get("text", "[no text]")
        logger.info(
            "%s: %s/5 %s",
            review["id"],
            review["rating"],
            text[:20],
        )