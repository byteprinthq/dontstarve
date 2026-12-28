# The image for the pretended server of tests/game.py: it runs the start command the way the usual images do.
# docker build -t byteprint-dontstarve-test:1 tests
FROM byteprint-game:1
# The start command of the usual egg needs "sed -u", which the small one of this image does not have.
USER root
RUN apk add --no-cache sed
USER container
CMD ["bash", "-c", "cd /home/container; START=$(echo ${STARTUP} | sed -e 's/{{/${/g' -e 's/}}/}/g'); eval ${START}"]
